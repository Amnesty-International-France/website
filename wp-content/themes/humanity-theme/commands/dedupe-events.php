<?php

declare(strict_types=1);

/**
 * Report the events the Prismic migration imported several times.
 *
 * The import left many events with broken UTC meta (an _EventEndDateUTC
 * before _EventStartDateUTC) or none at all, so TEC refused to create their
 * occurrence. The migration only checked whether an event existed through a
 * WP_Query on its slug, and The Events Calendar joins every tribe_events
 * query on its occurrences table: such an event is invisible to that check
 * (and answers 404) while its slug stays taken in wp_posts. Each new run
 * created a copy, which wp_unique_post_slug() suffixed -2, then -3.
 *
 * Duplicates are matched on their content, never on their slug: editors also
 * suffix yearly editions by hand (foire-aux-livres-mably1, -mably2), and those
 * have different dates and must be kept.
 *
 * The oldest event of a group is kept: usually the original, whose URL has no
 * suffix but answers 404 for lack of an occurrence. --repair rebuilds that
 * occurrence through TEC, which brings the original URL back online.
 *
 * --delete repairs first, then moves the copies to the trash once their kept
 * event is online. Each copy's slug, and its own former slugs, become former
 * slugs of the kept event: wp_old_slug_redirect() then answers the copy's URL
 * with a 301 to the kept event. Groups without a start date are trashed whole,
 * without redirect: none of their events can be online.
 *
 * Trashing has side effects to know before restoring an event:
 * - WordPress renames a trashed post <slug>__trashed, so its slug is free
 *   again: a new event with the same title can take it, and the old URL then
 *   shows that event instead of redirecting.
 * - A restored event comes back as a draft, under its former slug when still
 *   free. Its former slugs, moved to the kept event, are not given back: they
 *   keep redirecting to the kept event.
 * - WordPress empties the trash after EMPTY_TRASH_DAYS (30 by default), then
 *   the deletion is final. The redirects live on the kept event and remain.
 *
 * Usage (warnings go to stderr, hence 2>&1 to keep them in the log to share):
 *   wp amnesty dedupe-events
 *   wp amnesty dedupe-events --format=csv > doublons.csv
 *   wp amnesty dedupe-events --repair
 *   wp amnesty dedupe-events --delete > suppression.log 2>&1
 */

use TEC\Events\Custom_Tables\V1\Updates\Events;

if (! function_exists('amnesty_dedupe_events_normalise_text')) {
    /**
     * Reduce a text to what a reader sees: no markup, entities decoded,
     * whitespace collapsed. Two imports of the same Prismic document can differ
     * in markup only.
     *
     * @param string $text the raw text or HTML
     *
     * @return string
     */
    function amnesty_dedupe_events_normalise_text(string $text): string
    {
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}

if (! function_exists('amnesty_dedupe_events_fingerprint')) {
    /**
     * Content key shared by the copies of one imported event.
     *
     * The venue is compared by name: the migration matched venues on their
     * exact, published title only, so two copies may point at two venue posts
     * with the same name.
     *
     * @param object $event a row from amnesty_dedupe_events_fetch()
     *
     * @return string
     */
    function amnesty_dedupe_events_fingerprint(object $event): string
    {
        return md5(implode("\0", [
            amnesty_dedupe_events_normalise_text((string) $event->post_title),
            (string) $event->start_date,
            (string) $event->end_date,
            amnesty_dedupe_events_normalise_text((string) $event->venue),
            amnesty_dedupe_events_normalise_text((string) $event->post_content),
        ]));
    }
}

if (! function_exists('amnesty_dedupe_events_group')) {
    /**
     * Group events sharing a fingerprint, dropping the ones with no copy.
     *
     * @param array<int,object> $events rows from amnesty_dedupe_events_fetch()
     *
     * @return array<string,array<int,object>> groups of at least two events, by fingerprint
     */
    function amnesty_dedupe_events_group(array $events): array
    {
        $groups = [];

        foreach ($events as $event) {
            $groups[amnesty_dedupe_events_fingerprint($event)][] = $event;
        }

        return array_filter($groups, fn (array $group) => count($group) > 1);
    }
}

if (! function_exists('amnesty_dedupe_events_pick_keeper')) {
    /**
     * Choose the copy to keep in a group of duplicates.
     *
     * Each event carries ID, post_name, post_date, post_modified, post_status
     * and occurrences (rows in the TEC occurrences table; 0 means the event
     * answers 404 and is invisible to WP_Query).
     *
     * The oldest one is kept even without an occurrence, as agreed on
     * MAINT-323 (https://linear.app/les-tilleuls/issue/MAINT-323/seo-pages-orphelines-et-url-canoniques#comment-7bfbfb67):
     * it holds the original URL, and amnesty_dedupe_events_repair() brings it
     * back online.
     *
     * The oldest is the lowest ID, not the earliest post_date: the migration
     * copied the Prismic date into post_date, so a copy can carry an older
     * date than its original (soiree-debat-a-pechbonnieu-2 is dated
     * 2016-10-07, the original 2016-10-19).
     *
     * @param array<int,object> $group at least two duplicates, in no particular order
     *
     * @return object the event to keep, one of $group
     */
    function amnesty_dedupe_events_pick_keeper(array $group): object
    {
        usort($group, static function ($a, $b) {
            return (int) $a->ID <=> (int) $b->ID;
        });
        return $group[0];
    }
}

if (! function_exists('amnesty_dedupe_events_needs_repair')) {
    /**
     * Whether an event lacks its TEC occurrence, hence answers 404.
     *
     * NULL means the occurrences table does not exist: nothing to repair.
     *
     * @param object $event a row from amnesty_dedupe_events_fetch()
     *
     * @return bool
     */
    function amnesty_dedupe_events_needs_repair(object $event): bool
    {
        return '0' === (string) $event->occurrences;
    }
}

if (! function_exists('amnesty_dedupe_events_is_undated')) {
    /**
     * Whether an event has no start date. The fingerprint includes the start
     * date, so every event of a group shares it: testing one event tells for
     * its whole group.
     *
     * @param object $event a row from amnesty_dedupe_events_fetch()
     *
     * @return bool
     */
    function amnesty_dedupe_events_is_undated(object $event): bool
    {
        return '' === trim((string) $event->start_date);
    }
}

if (! function_exists('amnesty_dedupe_events_to_repair')) {
    /**
     * Events whose occurrence --repair must rebuild: every event without one,
     * except the copies of a group, which would go online next to their
     * original, and the events without a start date, which TEC cannot place.
     *
     * @param array<int,object>               $events rows from amnesty_dedupe_events_fetch()
     * @param array<string,array<int,object>> $groups result of amnesty_dedupe_events_group()
     *
     * @return array<int,object>
     */
    function amnesty_dedupe_events_to_repair(array $events, array $groups): array
    {
        $copies = [];

        foreach ($groups as $group) {
            $keeper = amnesty_dedupe_events_pick_keeper($group);

            foreach ($group as $event) {
                if ($event->ID !== $keeper->ID) {
                    $copies[$event->ID] = true;
                }
            }
        }

        return array_values(array_filter(
            $events,
            fn (object $event) => ! isset($copies[$event->ID])
                && amnesty_dedupe_events_needs_repair($event)
                && ! amnesty_dedupe_events_is_undated($event)
        ));
    }
}

if (! function_exists('amnesty_dedupe_events_deletion_plan')) {
    /**
     * Sort the groups for --delete.
     *
     * - copies: each copy with its kept event and the IDs of its group, when
     *   the kept event is online, either already or after the repair;
     * - undated: the events of the groups without a start date that have no
     *   occurrence, hence are offline;
     * - undated_online: those that still have an occurrence (or whose
     *   occurrences cannot be counted), left alone since they may be online;
     * - left: the kept events still offline, without an occurrence or not
     *   published (a private event answers 404 to visitors), whose copies stay
     *   online, since trashing them would take the event off the site.
     *
     * @param array<string,array<int,object>> $groups   result of amnesty_dedupe_events_group()
     * @param array<int,true>                 $repaired IDs of the events the repair brought online
     *
     * @return array{copies: array<int,array{0:object,1:object,2:array<int,int>}>, undated: array<int,object>, undated_online: array<int,object>, left: array<int,object>}
     */
    function amnesty_dedupe_events_deletion_plan(array $groups, array $repaired): array
    {
        $plan = [ 'copies' => [], 'undated' => [], 'undated_online' => [], 'left' => [] ];

        foreach ($groups as $group) {
            if (amnesty_dedupe_events_is_undated($group[0])) {
                foreach ($group as $event) {
                    $plan[amnesty_dedupe_events_needs_repair($event) ? 'undated' : 'undated_online'][] = $event;
                }

                continue;
            }

            $keeper = amnesty_dedupe_events_pick_keeper($group);

            $offline = 'publish' !== $keeper->post_status
                || (amnesty_dedupe_events_needs_repair($keeper) && ! isset($repaired[(int) $keeper->ID]));

            if ($offline) {
                $plan['left'][] = $keeper;

                continue;
            }

            $ids = array_map(fn (object $event) => (int) $event->ID, $group);

            foreach ($group as $event) {
                if ($event->ID !== $keeper->ID) {
                    $plan['copies'][] = [ $event, $keeper, $ids ];
                }
            }
        }

        return $plan;
    }
}

if (! function_exists('amnesty_dedupe_events_slugs')) {
    /**
     * Split the comma-separated old_slugs column of a fetched row.
     * sanitize_title() strips commas, so a slug never holds one.
     *
     * @param object $event a row from amnesty_dedupe_events_fetch()
     *
     * @return array<int,string>
     */
    function amnesty_dedupe_events_slugs(object $event): array
    {
        return array_values(array_filter(explode(',', (string) $event->old_slugs), 'strlen'));
    }
}

if (! function_exists('amnesty_dedupe_events_slug_holder')) {
    /**
     * Find another event already holding a slug as _wp_old_slug.
     *
     * _find_post_by_old_slug() returns any row matching the slug, in no
     * particular order: if another event holds it, the copy's URL could
     * redirect there instead of to the kept event.
     *
     * @global wpdb $wpdb
     *
     * @param string         $slug    the slug about to redirect to the kept event
     * @param array<int,int> $exclude IDs of the events of the copy's group
     *
     * @return int the ID of such an event, or 0
     */
    function amnesty_dedupe_events_slug_holder(string $slug, array $exclude): int
    {
        global $wpdb;

        $placeholders = implode(',', array_fill(0, count($exclude), '%d'));

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- only %d placeholders are interpolated
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT m.post_id FROM {$wpdb->postmeta} m
                JOIN {$wpdb->posts} p ON p.ID = m.post_id
                WHERE m.meta_key = '_wp_old_slug' AND m.meta_value = %s
                AND p.post_type = 'tribe_events' AND m.post_id NOT IN ($placeholders)
                LIMIT 1",
            array_merge([ $slug ], $exclude)
        ));
    }
}

if (! function_exists('amnesty_dedupe_events_trash_copy')) {
    /**
     * Move a copy to the trash, its URLs redirecting to the kept event.
     *
     * The copy's slug and its own former slugs are added as _wp_old_slug of the
     * kept event, once each: on the 404 left by the trashed copy,
     * wp_old_slug_redirect() finds the kept event and answers 301. The kept
     * event's old_slugs are updated in place, so the next copy of the group
     * sees them. When a redirect cannot be saved, or when an event outside
     * the group already holds one of the slugs as a former slug, the copy
     * stays online.
     *
     * @param object         $copy   a row from amnesty_dedupe_events_fetch()
     * @param object         $keeper the kept event of the copy's group
     * @param array<int,int> $group  IDs of every event of the copy's group
     *
     * @return bool whether the copy is in the trash
     */
    function amnesty_dedupe_events_trash_copy(object $copy, object $keeper, array $group): bool
    {
        $known   = amnesty_dedupe_events_slugs($keeper);
        $known[] = (string) $keeper->post_name;
        $slugs   = array_merge([ (string) $copy->post_name ], amnesty_dedupe_events_slugs($copy));

        foreach ($slugs as $slug) {
            $holder = amnesty_dedupe_events_slug_holder($slug, $group);

            if ($holder) {
                WP_CLI::warning(sprintf('event %d (%s): le slug %s est déjà un ancien slug de l\'événement %d', $copy->ID, $copy->post_name, $slug, $holder));

                return false;
            }
        }

        foreach ($slugs as $slug) {
            if (in_array($slug, $known, true)) {
                continue;
            }

            if (false === add_post_meta((int) $keeper->ID, '_wp_old_slug', $slug)) {
                return false;
            }

            $known[] = $slug;

            // The kept event is the same object for every copy of its group
            // (amnesty_dedupe_events_pick_keeper() returns one of its events),
            // so the next copy sees the slug just added and skips it.
            $keeper->old_slugs = implode(',', array_merge(amnesty_dedupe_events_slugs($keeper), [ $slug ]));
        }

        if (! wp_trash_post((int) $copy->ID)) {
            return false;
        }

        // _find_post_by_old_slug() ignores the post status: left on the
        // trashed copy, these rows could win over the kept event's. Removed
        // only once the copy is in the trash, so a copy left online keeps them.
        delete_post_meta((int) $copy->ID, '_wp_old_slug');

        // delete_post_meta() also returns false when there is nothing to
        // delete, so the rows are looked up again.
        if (metadata_exists('post', (int) $copy->ID, '_wp_old_slug')) {
            WP_CLI::warning(sprintf('event %d (%s): à la corbeille, mais ses anciens slugs n\'ont pas pu être supprimés : à retirer à la main', $copy->ID, $copy->post_name));
        }

        return true;
    }
}

if (! function_exists('amnesty_dedupe_events_utc_meta')) {
    /**
     * Compute the UTC meta of an event from its local dates, as TEC does when
     * an event is saved in the admin.
     *
     * @param string       $start    local start date, Y-m-d H:i:s
     * @param string       $end      local end date, Y-m-d H:i:s
     * @param DateTimeZone $timezone timezone of the local dates
     *
     * An empty or malformed date gives null: DateTimeImmutable would read the
     * first as "now" and throw on the second.
     *
     * @return array{_EventStartDateUTC: string, _EventEndDateUTC: string, _EventDuration: int}|null
     */
    function amnesty_dedupe_events_utc_meta(string $start, string $end, DateTimeZone $timezone): ?array
    {
        $start_date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $start, $timezone);
        $end_date   = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $end, $timezone);

        if (! $start_date || ! $end_date || $start_date->format('Y-m-d H:i:s') !== $start || $end_date->format('Y-m-d H:i:s') !== $end) {
            return null;
        }

        $utc        = new DateTimeZone('UTC');
        $start_date = $start_date->setTimezone($utc);
        $end_date   = $end_date->setTimezone($utc);

        return [
            '_EventStartDateUTC' => $start_date->format('Y-m-d H:i:s'),
            '_EventEndDateUTC'   => $end_date->format('Y-m-d H:i:s'),
            '_EventDuration'     => $end_date->getTimestamp() - $start_date->getTimestamp(),
        ];
    }
}

if (! function_exists('amnesty_dedupe_events_repair')) {
    /**
     * Rebuild the TEC occurrence of an event from its post meta.
     *
     * Updates\Events::update() is what TEC runs when an event is saved in the
     * admin: it upserts the wp_tec_events row, then regenerates the
     * occurrences. It reads the UTC dates and the duration from the post meta
     * as they are, and returns false, without throwing, when they give a
     * negative duration. The import left such meta (an _EventEndDateUTC before
     * _EventStartDateUTC) or none at all, so they are first rebuilt from the
     * local dates and the event timezone. An event without _EventTimezone gets
     * the site one, saved as its timezone, since TEC refuses an empty one.
     *
     * When the local dates are empty or malformed, nothing is written. When
     * TEC still creates no occurrence, the previous meta are put back.
     *
     * @global wpdb $wpdb
     *
     * @param object $event a row from amnesty_dedupe_events_fetch()
     *
     * @return bool whether the event has an occurrence afterwards
     */
    function amnesty_dedupe_events_repair(object $event): bool
    {
        global $wpdb;

        if (! function_exists('tribe') || ! class_exists(Events::class) || ! class_exists(Tribe__Timezones::class)) {
            return false;
        }

        $post_id  = (int) $event->ID;
        $stored   = get_post_meta($post_id, '_EventTimezone', true);
        $timezone = Tribe__Timezones::build_timezone_object($stored ?: null);
        $utc_meta = amnesty_dedupe_events_utc_meta((string) $event->start_date, (string) $event->end_date, $timezone);

        if (null === $utc_meta) {
            return false;
        }

        // TEC reads _EventTimezone as is and rejects an empty one.
        if (! $stored) {
            $utc_meta['_EventTimezone'] = $timezone->getName();
        }

        $previous = [];

        foreach ($utc_meta as $key => $value) {
            $previous[$key] = metadata_exists('post', $post_id, $key) ? get_post_meta($post_id, $key, true) : null;
            update_post_meta($post_id, $key, $value);
        }

        tribe(Events::class)->update($post_id);

        $occurrences = $wpdb->prefix . 'tec_occurrences';

        if ($wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $occurrences WHERE post_id = %d", $post_id)) > 0) {
            return true;
        }

        foreach ($previous as $key => $value) {
            null === $value ? delete_post_meta($post_id, $key) : update_post_meta($post_id, $key, $value);
        }

        return false;
    }
}

if (! function_exists('amnesty_dedupe_events_fetch')) {
    /**
     * Load every published or private event straight from the tables.
     *
     * WP_Query is avoided on purpose: TEC would hide the events that have no
     * occurrence, which are precisely the originals left behind.
     *
     * An event may have several _EventVenueID: their names are joined in a
     * subquery, so that each event stays on one row and cannot become its own
     * duplicate. Its former slugs (_wp_old_slug) are joined the same way.
     *
     * @global wpdb $wpdb
     *
     * @return array<int,object>
     */
    function amnesty_dedupe_events_fetch(): array
    {
        global $wpdb;

        $occurrences = $wpdb->prefix . 'tec_occurrences';
        $has_table   = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $occurrences)) === $occurrences;

        $occurrence_count = $has_table
            ? "(SELECT COUNT(*) FROM {$occurrences} o WHERE o.post_id = p.ID)"
            : 'NULL';

        // GROUP_CONCAT cuts its result at 1024 bytes by default, which would
        // drop former slugs and venue names without warning.
        $wpdb->query('SET SESSION group_concat_max_len = 1048576');

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return $wpdb->get_results(
            "SELECT p.ID, p.post_name, p.post_title, p.post_content, p.post_status, p.post_date, p.post_modified,
                start_meta.meta_value AS start_date,
                end_meta.meta_value AS end_date,
                (SELECT GROUP_CONCAT(venue.post_title ORDER BY venue.post_title SEPARATOR ' / ')
                    FROM {$wpdb->postmeta} venue_meta
                    JOIN {$wpdb->posts} venue ON venue.ID = venue_meta.meta_value
                    WHERE venue_meta.post_id = p.ID AND venue_meta.meta_key = '_EventVenueID') AS venue,
                (SELECT GROUP_CONCAT(slug_meta.meta_value ORDER BY slug_meta.meta_id SEPARATOR ',')
                    FROM {$wpdb->postmeta} slug_meta
                    WHERE slug_meta.post_id = p.ID AND slug_meta.meta_key = '_wp_old_slug') AS old_slugs,
                {$occurrence_count} AS occurrences
            FROM {$wpdb->posts} p
            LEFT JOIN {$wpdb->postmeta} start_meta ON start_meta.post_id = p.ID AND start_meta.meta_key = '_EventStartDate'
            LEFT JOIN {$wpdb->postmeta} end_meta ON end_meta.post_id = p.ID AND end_meta.meta_key = '_EventEndDate'
            WHERE p.post_type = 'tribe_events' AND p.post_status IN ('publish', 'private')
            ORDER BY p.ID"
        );
    }
}

if (! function_exists('amnesty_dedupe_events_run_repair')) {
    /**
     * Rebuild the occurrence of each event, reporting every outcome.
     *
     * @param array<int,object> $to_fix result of amnesty_dedupe_events_to_repair()
     *
     * @return array<int,true> IDs of the events brought online
     */
    function amnesty_dedupe_events_run_repair(array $to_fix): array
    {
        $repaired = [];

        foreach ($to_fix as $event) {
            if (amnesty_dedupe_events_repair($event)) {
                WP_CLI::log(sprintf('event %d (%s): occurrence recréée', $event->ID, $event->post_name));
                $repaired[(int) $event->ID] = true;

                continue;
            }

            WP_CLI::warning(sprintf('event %d (%s): réparation impossible, ses éventuelles copies doivent être conservées', $event->ID, $event->post_name));
        }

        WP_CLI::success(sprintf('%d événements réparés, %d échecs.', count($repaired), count($to_fix) - count($repaired)));

        return $repaired;
    }
}

if (! function_exists('amnesty_dedupe_events_run_trash_undated')) {
    /**
     * Trash the events without a start date, without redirect: none is online.
     *
     * @param array<int,object> $events the undated events of the deletion plan
     *
     * @return int how many went to the trash
     */
    function amnesty_dedupe_events_run_trash_undated(array $events): int
    {
        $trashed = 0;

        foreach ($events as $event) {
            if (wp_trash_post((int) $event->ID)) {
                // Left on a trashed post, they could win over another event's.
                delete_post_meta((int) $event->ID, '_wp_old_slug');
                WP_CLI::log(sprintf('event %d (%s): sans date, à la corbeille', $event->ID, $event->post_name));
                $trashed++;

                continue;
            }

            WP_CLI::warning(sprintf('event %d (%s): sans date, mise à la corbeille impossible', $event->ID, $event->post_name));
        }

        return $trashed;
    }
}

if (! function_exists('amnesty_dedupe_events_run_delete')) {
    /**
     * Trash the copies and the undated events, reporting every outcome.
     *
     * @param array{copies: array<int,array{0:object,1:object,2:array<int,int>}>, undated: array<int,object>, undated_online: array<int,object>, left: array<int,object>} $plan result of amnesty_dedupe_events_deletion_plan()
     *
     * @return void
     */
    function amnesty_dedupe_events_run_delete(array $plan): void
    {
        $trashed = 0;

        foreach ($plan['copies'] as [ $copy, $keeper, $group ]) {
            if (amnesty_dedupe_events_trash_copy($copy, $keeper, $group)) {
                WP_CLI::log(sprintf('event %d (%s): à la corbeille, redirigé vers %d (%s)', $copy->ID, $copy->post_name, $keeper->ID, $keeper->post_name));
                $trashed++;

                continue;
            }

            WP_CLI::warning(sprintf('event %d (%s): mise à la corbeille impossible, copie conservée', $copy->ID, $copy->post_name));
        }

        $trashed += amnesty_dedupe_events_run_trash_undated($plan['undated']);

        foreach ($plan['undated_online'] as $event) {
            WP_CLI::warning(sprintf('event %d (%s): sans date mais avec une occurrence, conservé', $event->ID, $event->post_name));
        }

        foreach ($plan['left'] as $keeper) {
            WP_CLI::warning(sprintf('event %d (%s): hors ligne, ses copies restent en ligne', $keeper->ID, $keeper->post_name));
        }

        WP_CLI::success(sprintf(
            '%d événements à la corbeille sur %d, %d groupes laissés en ligne.',
            $trashed,
            count($plan['copies']) + count($plan['undated']),
            count($plan['left'])
        ));
    }
}

if (! function_exists('amnesty_dedupe_events_command')) {
    /**
     * WP-CLI entrypoint.
     *
     * ## OPTIONS
     *
     * [--format=<format>]
     * : Output format of the duplicates list.
     * ---
     * default: table
     * options:
     *   - table
     *   - csv
     *   - json
     * ---
     *
     * [--repair]
     * : Rebuild the missing occurrence of every event, copies excepted. Nothing is removed.
     *
     * [--delete]
     * : Repair, then move to the trash the copies whose kept event is online, redirecting them to it, and every event of the groups without a start date.
     *
     * @param array $args       positional arguments (unused)
     * @param array $assoc_args associative arguments
     *
     * @return void
     */
    function amnesty_dedupe_events_command($args, $assoc_args): void
    {
        $events  = amnesty_dedupe_events_fetch();
        $groups  = amnesty_dedupe_events_group($events);
        $rows    = [];
        $to_fix  = amnesty_dedupe_events_to_repair($events, $groups);

        foreach ($groups as $fingerprint => $group) {
            $keeper  = amnesty_dedupe_events_pick_keeper($group);
            $undated = amnesty_dedupe_events_is_undated($group[0]);

            foreach ($group as $event) {
                // --delete trashes every event of an undated group, keeper included.
                $is_keeper = $event->ID === $keeper->ID && ! $undated;

                $rows[] = [
                    'groupe'      => substr($fingerprint, 0, 8),
                    'action'      => $is_keeper ? 'garder' : 'supprimer',
                    'reparer'     => $is_keeper && amnesty_dedupe_events_needs_repair($event) ? 'oui' : '',
                    'ID'          => $event->ID,
                    'slug'        => $event->post_name,
                    'statut'      => $event->post_status,
                    'occurrences' => $event->occurrences ?? 'n/a',
                    'publie'      => $event->post_date,
                    'modifie'     => $event->post_modified,
                    'debut'       => $event->start_date,
                    'titre'       => $event->post_title,
                ];
            }
        }

        $format = $assoc_args['format'] ?? 'table';

        if ($rows) {
            WP_CLI\Utils\format_items($format, $rows, array_keys($rows[0]));
        }

        if ('table' === $format) {
            $orphans = count(array_filter($events, 'amnesty_dedupe_events_needs_repair'));

            WP_CLI::success(sprintf(
                '%d événements inspectés, %d groupes de doublons, %d copies en trop, %d événements à réparer. %d événements sans occurrence (404) au total.',
                count($events),
                count($groups),
                count($rows) - count($groups),
                count($to_fix),
                $orphans
            ));
        }

        $delete = (bool) ($assoc_args['delete'] ?? false);

        if (! $delete && ! (bool) ($assoc_args['repair'] ?? false)) {
            return;
        }

        $repaired = amnesty_dedupe_events_run_repair($to_fix);

        if ($delete) {
            amnesty_dedupe_events_run_delete(amnesty_dedupe_events_deletion_plan($groups, $repaired));
        }

        WP_CLI::log('Pensez à purger le cache : wp-cli cloudflare cache_purge');
    }
}

WP_CLI::add_command('amnesty dedupe-events', 'amnesty_dedupe_events_command');
