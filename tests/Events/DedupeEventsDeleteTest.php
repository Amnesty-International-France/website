<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../wp-content/themes/humanity-theme/commands/dedupe-events.php';

if (! function_exists('add_post_meta')) {
    /**
     * Records the meta added; $GLOBALS['__phpunit_add_post_meta_result'] is returned.
     */
    function add_post_meta(int $post_id, string $meta_key, mixed $meta_value, bool $unique = false): int|false
    {
        $GLOBALS['__phpunit_add_post_meta_calls'][] = [ $post_id, $meta_key, $meta_value ];

        return $GLOBALS['__phpunit_add_post_meta_result'];
    }
}

if (! function_exists('delete_post_meta')) {
    /**
     * Records the meta deleted.
     */
    function delete_post_meta(int $post_id, string $meta_key, mixed $meta_value = ''): bool
    {
        $GLOBALS['__phpunit_delete_post_meta_calls'][] = [ $post_id, $meta_key ];

        return true;
    }
}

if (! function_exists('metadata_exists')) {
    /**
     * Returns $GLOBALS['__phpunit_metadata_exists_result'].
     */
    function metadata_exists(string $meta_type, int $object_id, string $meta_key): bool
    {
        return $GLOBALS['__phpunit_metadata_exists_result'];
    }
}

if (! function_exists('wp_trash_post')) {
    /**
     * Records the posts trashed; $GLOBALS['__phpunit_wp_trash_post_result'] is returned.
     */
    function wp_trash_post(int $post_id = 0): object|false|null
    {
        $GLOBALS['__phpunit_wp_trash_post_calls'][] = $post_id;

        return $GLOBALS['__phpunit_wp_trash_post_result'];
    }
}

/**
 * The copies of an imported event go to the trash, and their URLs redirect to
 * the kept event through the core old-slug redirect.
 */
final class DedupeEventsDeleteTest extends TestCase
{
    /**
     * IDs of the kept event and its copies in the scenarios below.
     */
    private const GROUP = [ 60000, 76486, 91210 ];

    protected function setUp(): void
    {
        $GLOBALS['__phpunit_add_post_meta_calls']  = [];
        $GLOBALS['__phpunit_add_post_meta_result'] = 1;
        $GLOBALS['__phpunit_delete_post_meta_calls'] = [];
        $GLOBALS['__phpunit_wp_trash_post_calls']  = [];
        $GLOBALS['__phpunit_wp_trash_post_result'] = (object) [ 'ID' => 0 ];
        $GLOBALS['wpdb']                           = new wpdb();
        $GLOBALS['__phpunit_metadata_exists_result'] = false;
        $GLOBALS['__phpunit_wp_cli_messages']      = [];
    }

    /**
     * Build an event row as amnesty_dedupe_events_fetch() returns it.
     *
     * @param array<string,mixed> $fields
     */
    private function event(array $fields): object
    {
        return (object) array_merge([
            'ID'            => '1',
            'post_name'     => 'expo-femmes-rambouillet',
            'post_title'    => 'Expo femmes à Rambouillet',
            'post_content'  => '<p>Exposition.</p>',
            'post_status'   => 'publish',
            'post_date'     => '2024-10-01 10:00:00',
            'post_modified' => '2025-12-05 10:00:00',
            'start_date'    => '2024-11-02 10:00:00',
            'end_date'      => '2024-11-02 18:00:00',
            'venue'         => 'Place de la légion d’honneur, 78120 Rambouillet',
            'occurrences'   => '1',
            'old_slugs'     => null,
        ], $fields);
    }

    public function testCopySlugRedirectsToTheKeeperThenTheCopyIsTrashed(): void
    {
        $keeper = $this->event([ 'ID' => '60000' ]);
        $copy   = $this->event([ 'ID' => '76486', 'post_name' => 'expo-femmes-rambouillet-2' ]);

        $this->assertTrue(amnesty_dedupe_events_trash_copy($copy, $keeper, self::GROUP));
        $this->assertSame([ [ 60000, '_wp_old_slug', 'expo-femmes-rambouillet-2' ] ], $GLOBALS['__phpunit_add_post_meta_calls']);
        $this->assertSame([ 76486 ], $GLOBALS['__phpunit_wp_trash_post_calls']);
    }

    /**
     * A copy renamed in the admin keeps its former URLs in _wp_old_slug. The
     * core lookup ignores the post status, so the rows left on the trashed
     * copy could win over the kept event's: they are removed.
     */
    public function testOldSlugsOfTheCopyMoveToTheKeeper(): void
    {
        $keeper = $this->event([ 'ID' => '60000' ]);
        $copy   = $this->event([ 'ID' => '76486', 'post_name' => 'expo-femmes-2', 'old_slugs' => 'expo-femmes-rambouillet-2,expo-2024' ]);

        amnesty_dedupe_events_trash_copy($copy, $keeper, self::GROUP);

        $this->assertSame(
            [ 'expo-femmes-2', 'expo-femmes-rambouillet-2', 'expo-2024' ],
            array_column($GLOBALS['__phpunit_add_post_meta_calls'], 2)
        );
        $this->assertSame([ [ 76486, '_wp_old_slug' ] ], $GLOBALS['__phpunit_delete_post_meta_calls']);
    }

    public function testOldSlugTheKeeperAlreadyHasIsNotAddedTwice(): void
    {
        $keeper = $this->event([ 'ID' => '60000', 'old_slugs' => 'expo-2024' ]);
        $copy   = $this->event([ 'ID' => '76486', 'post_name' => 'expo-femmes-rambouillet-2', 'old_slugs' => 'expo-2024' ]);

        amnesty_dedupe_events_trash_copy($copy, $keeper, self::GROUP);

        $this->assertSame([ 'expo-femmes-rambouillet-2' ], array_column($GLOBALS['__phpunit_add_post_meta_calls'], 2));
    }

    /**
     * Two copies of one group sharing an old slug: the second one must see the
     * slug the first one gave the keeper.
     */
    public function testOldSlugSharedByTwoCopiesIsAddedOnce(): void
    {
        $keeper = $this->event([ 'ID' => '60000' ]);

        amnesty_dedupe_events_trash_copy($this->event([ 'ID' => '76486', 'post_name' => 'expo-femmes-rambouillet-2', 'old_slugs' => 'expo-2024' ]), $keeper, self::GROUP);
        amnesty_dedupe_events_trash_copy($this->event([ 'ID' => '91210', 'post_name' => 'expo-femmes-rambouillet-3', 'old_slugs' => 'expo-2024' ]), $keeper, self::GROUP);

        $this->assertSame(
            [ 'expo-femmes-rambouillet-2', 'expo-2024', 'expo-femmes-rambouillet-3' ],
            array_column($GLOBALS['__phpunit_add_post_meta_calls'], 2)
        );
    }

    /**
     * Without its redirect, the copy's URL would only answer 404.
     */
    public function testCopyIsNotTrashedWhenItsRedirectCannotBeSaved(): void
    {
        $GLOBALS['__phpunit_add_post_meta_result'] = false;

        $trashed = amnesty_dedupe_events_trash_copy(
            $this->event([ 'ID' => '76486', 'post_name' => 'expo-femmes-rambouillet-2' ]),
            $this->event([ 'ID' => '60000' ]),
            self::GROUP
        );

        $this->assertFalse($trashed);
        $this->assertSame([], $GLOBALS['__phpunit_wp_trash_post_calls']);
    }

    /**
     * A copy left online keeps its former slugs: they are only removed once it
     * is in the trash.
     */
    public function testFailedTrashIsReportedAndKeepsTheCopyOldSlugs(): void
    {
        $GLOBALS['__phpunit_wp_trash_post_result'] = false;

        $trashed = amnesty_dedupe_events_trash_copy(
            $this->event([ 'ID' => '76486', 'post_name' => 'expo-femmes-rambouillet-2', 'old_slugs' => 'expo-2024' ]),
            $this->event([ 'ID' => '60000' ]),
            self::GROUP
        );

        $this->assertFalse($trashed);
        $this->assertSame([], $GLOBALS['__phpunit_delete_post_meta_calls']);
    }

    /**
     * The core lookup returns any event holding the slug: an event outside the
     * group could take the copy's redirect.
     */
    public function testCopyStaysWhenAnotherEventHoldsItsSlug(): void
    {
        $GLOBALS['wpdb']->var_result = '55555';

        $trashed = amnesty_dedupe_events_trash_copy(
            $this->event([ 'ID' => '76486', 'post_name' => 'expo-femmes-rambouillet-2' ]),
            $this->event([ 'ID' => '60000' ]),
            self::GROUP
        );

        $this->assertFalse($trashed);
        $this->assertSame([], $GLOBALS['__phpunit_add_post_meta_calls']);
        $this->assertSame([], $GLOBALS['__phpunit_wp_trash_post_calls']);
        $this->assertStringContainsString('NOT IN (60000,76486,91210)', $GLOBALS['wpdb']->calls[0]['query']);
        $this->assertStringContainsString("meta_value = 'expo-femmes-rambouillet-2'", $GLOBALS['wpdb']->calls[0]['query']);
    }

    #[DataProvider('undatedCases')]
    public function testUndatedEvent(?string $start_date, bool $expected): void
    {
        $this->assertSame($expected, amnesty_dedupe_events_is_undated($this->event([ 'start_date' => $start_date ])));
    }

    /**
     * @return iterable<string, array{?string, bool}>
     */
    public static function undatedCases(): iterable
    {
        yield 'no _EventStartDate meta' => [ null, true ];
        yield 'empty _EventStartDate' => [ '', true ];
        yield 'dated' => [ '2024-11-02 10:00:00', false ];
    }

    /**
     * An event without a start date cannot get an occurrence: repairing it only
     * fails.
     */
    public function testUndatedEventsAreNotRepaired(): void
    {
        $events = [
            $this->event([ 'ID' => '1', 'post_title' => 'Sans date', 'start_date' => null, 'end_date' => null, 'occurrences' => '0' ]),
            $this->event([ 'ID' => '2', 'post_title' => 'Sans date', 'start_date' => null, 'end_date' => null, 'occurrences' => '0' ]),
            $this->event([ 'ID' => '3', 'post_title' => 'Daté', 'occurrences' => '0' ]),
        ];

        $to_repair = amnesty_dedupe_events_to_repair($events, amnesty_dedupe_events_group($events));

        $this->assertSame([ '3' ], array_column($to_repair, 'ID'));
    }

    /**
     * @param array<int,true> $repaired
     */
    #[DataProvider('onlineKeeperCases')]
    public function testCopiesOfAnOnlineKeeperAreTrashed(string $occurrences, array $repaired): void
    {
        $keeper = $this->event([ 'ID' => '60000', 'occurrences' => $occurrences ]);
        $copy   = $this->event([ 'ID' => '76486', 'post_name' => 'expo-femmes-rambouillet-2' ]);

        $plan = amnesty_dedupe_events_deletion_plan([ 'group' => [ $copy, $keeper ] ], $repaired);

        $this->assertSame([ [ '76486', '60000' ] ], $this->pairs($plan['copies']));
        $this->assertSame([], $plan['left']);
    }

    /**
     * @return iterable<string, array{string, array<int,true>}>
     */
    public static function onlineKeeperCases(): iterable
    {
        yield 'already online' => [ '1', [] ];
        yield 'repaired' => [ '0', [ 60000 => true ] ];
    }

    /**
     * Trashing the copies would take the event off the site, so they stay
     * online while the kept event is offline.
     */
    #[DataProvider('offlineKeeperCases')]
    public function testCopiesStayWhenTheKeeperIsStillOffline(string $occurrences, string $status): void
    {
        $keeper = $this->event([ 'ID' => '60000', 'occurrences' => $occurrences, 'post_status' => $status ]);
        $copy   = $this->event([ 'ID' => '76486', 'post_name' => 'expo-femmes-rambouillet-2' ]);

        $plan = amnesty_dedupe_events_deletion_plan([ 'group' => [ $keeper, $copy ] ], []);

        $this->assertSame([], $plan['copies']);
        $this->assertSame([ '60000' ], array_column($plan['left'], 'ID'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function offlineKeeperCases(): iterable
    {
        yield 'no occurrence, not repaired' => [ '0', 'publish' ];
        yield 'private, with an occurrence' => [ '1', 'private' ];
    }

    /**
     * No event of an undated group can be online, so all of them go to the
     * trash, without a redirect.
     */
    public function testEveryEventOfAnUndatedGroupIsTrashed(): void
    {
        $group = [
            $this->event([ 'ID' => '60000', 'start_date' => null, 'occurrences' => '0' ]),
            $this->event([ 'ID' => '76486', 'start_date' => null, 'occurrences' => '0' ]),
        ];

        $plan = amnesty_dedupe_events_deletion_plan([ 'group' => $group ], []);

        $this->assertSame([ '60000', '76486' ], array_column($plan['undated'], 'ID'));
        $this->assertSame([], $plan['copies']);
        $this->assertSame([], $plan['left']);
    }

    /**
     * An undated event that still has an occurrence may be online: trashing it
     * without a redirect would take its page off the site.
     */
    public function testUndatedEventWithAnOccurrenceStays(): void
    {
        $group = [
            $this->event([ 'ID' => '60000', 'start_date' => null, 'occurrences' => '0' ]),
            $this->event([ 'ID' => '76486', 'start_date' => null, 'occurrences' => '1' ]),
        ];

        $plan = amnesty_dedupe_events_deletion_plan([ 'group' => $group ], []);

        $this->assertSame([ '60000' ], array_column($plan['undated'], 'ID'));
        $this->assertSame([ '76486' ], array_column($plan['undated_online'], 'ID'));
    }

    /**
     * The deletion log names the groups left online and counts only the events
     * really trashed.
     */
    public function testDeletionReportNamesTheGroupsLeftOnline(): void
    {
        $GLOBALS['__phpunit_wp_cli_messages'] = [];

        amnesty_dedupe_events_run_delete([
            'copies'  => [ [ $this->event([ 'ID' => '76486', 'post_name' => 'expo-femmes-rambouillet-2' ]), $this->event([ 'ID' => '60000' ]), self::GROUP ] ],
            'undated' => [ $this->event([ 'ID' => '70000', 'post_name' => 'sans-date', 'start_date' => null ]) ],
            'undated_online' => [],
            'left'    => [ $this->event([ 'ID' => '50000', 'post_name' => 'soiree-debat', 'occurrences' => '0' ]) ],
        ]);

        $messages = $GLOBALS['__phpunit_wp_cli_messages'];

        $this->assertSame([ 76486, 70000 ], $GLOBALS['__phpunit_wp_trash_post_calls']);
        $this->assertContains(
            [ 'level' => 'warning', 'message' => 'event 50000 (soiree-debat): hors ligne, ses copies restent en ligne' ],
            $messages
        );
        $this->assertSame(
            [ 'level' => 'success', 'message' => '2 événements à la corbeille sur 2, 1 groupes laissés en ligne.' ],
            end($messages)
        );
    }

    /**
     * Left on a trashed post, its former slugs could win over another
     * event's in the core lookup.
     */
    public function testTrashedUndatedEventLosesItsOldSlugs(): void
    {
        amnesty_dedupe_events_run_trash_undated([ $this->event([ 'ID' => '70000', 'post_name' => 'sans-date', 'start_date' => null ]) ]);

        $this->assertSame([ [ 70000, '_wp_old_slug' ] ], $GLOBALS['__phpunit_delete_post_meta_calls']);
    }

    /**
     * delete_post_meta() cannot tell a failure from nothing to delete: rows
     * still there after it are reported.
     */
    public function testOldSlugsLeftOnATrashedCopyAreReported(): void
    {
        $GLOBALS['__phpunit_metadata_exists_result'] = true;

        $trashed = amnesty_dedupe_events_trash_copy(
            $this->event([ 'ID' => '76486', 'post_name' => 'expo-femmes-rambouillet-2', 'old_slugs' => 'expo-2024' ]),
            $this->event([ 'ID' => '60000' ]),
            self::GROUP
        );

        $this->assertTrue($trashed);
        $this->assertSame('warning', end($GLOBALS['__phpunit_wp_cli_messages'])['level']);
        $this->assertStringContainsString('event 76486', end($GLOBALS['__phpunit_wp_cli_messages'])['message']);
    }

    public function testFailedTrashIsLeftOutOfTheCount(): void
    {
        $GLOBALS['__phpunit_wp_cli_messages']      = [];
        $GLOBALS['__phpunit_wp_trash_post_result'] = false;

        amnesty_dedupe_events_run_delete([ 'copies' => [], 'undated' => [ $this->event([ 'ID' => '70000', 'post_name' => 'sans-date', 'start_date' => null ]) ], 'undated_online' => [], 'left' => [] ]);

        $messages = $GLOBALS['__phpunit_wp_cli_messages'];

        $this->assertSame('warning', $messages[0]['level']);
        $this->assertSame('0 événements à la corbeille sur 1, 0 groupes laissés en ligne.', end($messages)['message']);
    }

    /**
     * @param array<int,array{0:object,1:object}> $copies
     *
     * @return array<int,array{0:string,1:string}> copy and keeper IDs
     */
    private function pairs(array $copies): array
    {
        return array_map(fn (array $pair) => [ $pair[0]->ID, $pair[1]->ID ], $copies);
    }
}
