<?php

declare(strict_types=1);

namespace Amnesty\Admin;

use WP_Post;

/**
 * Keeps a copy of every deleted menu, so that it can be restored from Appearance > Menus
 * without a rollback (AIF-505).
 *
 * WordPress deletes the items of a menu before the menu itself and fires no hook before
 * it, so the menu is captured when its first item is about to be deleted (or, for an empty
 * menu, before its term is deleted), and the copy is only kept once the menu is deleted.
 *
 * @package Amnesty\Admin
 */
final class Nav_Menu_Backup
{
    public const OPTION = 'amnesty_nav_menu_backups';

    public const RESTORE_ACTION = 'amnesty_restore_nav_menu';

    private const LOCK = 'amnesty_nav_menu_restore_lock';

    private const MAX_BACKUPS = 10;

    private const RETENTION = 30 * DAY_IN_SECONDS;

    /**
     * Menus captured during the current request, by menu id.
     *
     * @var array<int,array<string,mixed>>
     */
    private static array $captured = [];

    public static function register(): void
    {
        add_action('before_delete_post', [ self::class, 'capture_from_item' ], 10, 2);
        add_action('pre_delete_term', [ self::class, 'capture_from_term' ], 10, 2);
        add_action('wp_delete_nav_menu', [ self::class, 'persist' ]);
        add_action('admin_post_' . self::RESTORE_ACTION, [ self::class, 'restore' ]);
        add_action('admin_notices', [ self::class, 'render_notice' ]);
    }

    public static function capture_from_item(int $post_id, WP_Post $post): void
    {
        if ('nav_menu_item' !== $post->post_type) {
            return;
        }

        $menus = wp_get_object_terms($post_id, 'nav_menu', [ 'fields' => 'ids' ]);

        if (is_array($menus) && $menus) {
            self::capture((int) $menus[0]);
        }
    }

    public static function capture_from_term(int $term_id, string $taxonomy): void
    {
        if ('nav_menu' === $taxonomy) {
            self::capture($term_id);
        }
    }

    /**
     * Snapshot a menu, its display locations and its items, once per request.
     */
    private static function capture(int $menu_id): void
    {
        if (isset(self::$captured[ $menu_id ])) {
            return;
        }

        $menu = wp_get_nav_menu_object($menu_id);

        if (! $menu) {
            return;
        }

        $items = [];

        // The saved items as they are: unlike wp_get_nav_menu_items(), no item is left out
        // (outside wp-admin, the items whose page is in the trash) and no filter replaces them
        // (the language selector).
        $posts = get_posts([
            'post_type'              => 'nav_menu_item',
            'post_status'            => 'publish',
            'numberposts'            => -1,
            'orderby'                => 'menu_order',
            'order'                  => 'ASC',
            'update_post_term_cache' => false,
            'tax_query'              => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
                [
                    'taxonomy' => 'nav_menu',
                    'field'    => 'term_taxonomy_id',
                    'terms'    => $menu->term_taxonomy_id,
                ],
            ],
        ]);

        foreach (array_map('wp_setup_nav_menu_item', $posts) as $item) {
            $items[] = [
                'id'          => (int) $item->ID,
                'parent'      => (int) $item->menu_item_parent,
                'position'    => (int) $item->menu_order,
                'type'        => (string) $item->type,
                'object'      => (string) $item->object,
                'object_id'   => (int) $item->object_id,
                'url'         => (string) $item->url,
                'title'       => (string) $item->post_title,
                'attr_title'  => (string) $item->attr_title,
                'description' => (string) $item->post_content,
                'target'      => (string) $item->target,
                'classes'     => implode(' ', array_filter((array) $item->classes)),
                'xfn'         => (string) $item->xfn,
            ];
        }

        self::$captured[ $menu_id ] = [
            'name'      => $menu->name,
            'locations' => array_keys(array_filter(
                get_nav_menu_locations(),
                static fn ($location_menu_id) => (int) $location_menu_id === $menu_id
            )),
            'items'     => $items,
        ];
    }

    /**
     * Keep the copy of a menu that has just been deleted.
     */
    public static function persist(int $menu_id): void
    {
        if (! isset(self::$captured[ $menu_id ])) {
            return;
        }

        $backup = self::$captured[ $menu_id ] + [
            'key'        => wp_generate_uuid4(),
            'deleted_at' => time(),
            'deleted_by' => get_current_user_id(),
        ];

        unset(self::$captured[ $menu_id ]);

        $backups = self::backups();
        array_unshift($backups, $backup);

        update_option(self::OPTION, array_slice($backups, 0, self::MAX_BACKUPS), false);
    }

    /**
     * The kept copies, most recent first, without the expired ones.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function backups(): array
    {
        $backups = get_option(self::OPTION, []);

        if (! is_array($backups)) {
            return [];
        }

        $limit = time() - self::RETENTION;

        return array_values(array_filter(
            $backups,
            static fn ($backup) => is_array($backup) && isset($backup['key']) && (int) $backup['deleted_at'] >= $limit
        ));
    }

    /**
     * Recreate a deleted menu from its copy (admin-post handler).
     */
    public static function restore(): void
    {
        $key = isset($_GET['backup']) ? sanitize_key(wp_unslash($_GET['backup'])) : '';

        check_admin_referer(self::RESTORE_ACTION . '_' . $key);

        if (! current_user_can('edit_theme_options')) {
            wp_die(esc_html__('Vous n’avez pas l’autorisation de modifier les menus.', 'amnesty'), 403);
        }

        // Two restorations at once (double click, second tab) would both read the copy
        // before the first one removes it, and create the menu twice.
        // The browser shows the response to the last click: back to the menus with a message,
        // rather than an error page while the menu is being restored by the first click.
        if (! self::lock()) {
            self::redirect_unavailable();
        }

        $backups = self::backups();
        $index   = array_search($key, array_column($backups, 'key'), true);

        if (false === $index) {
            self::unlock();
            self::redirect_unavailable();
        }

        // The copy leaves the list before the menu is created, and goes back if it cannot be.
        $backup = $backups[ $index ];
        array_splice($backups, $index, 1);
        update_option(self::OPTION, $backups, false);

        $menu_id = wp_create_nav_menu(self::available_name((string) $backup['name']));

        if (is_wp_error($menu_id)) {
            update_option(self::OPTION, array_merge([ $backup ], self::backups()), false);
            self::unlock();
            wp_die(esc_html($menu_id->get_error_message()));
        }

        self::unlock();

        self::restore_items($menu_id, $backup['items']);
        $occupied = self::restore_locations($menu_id, $backup['locations']);

        wp_safe_redirect(add_query_arg(
            [
                'action'                 => 'edit',
                'menu'                   => $menu_id,
                'amnesty-menu-restored'  => 1,
                'amnesty-menu-occupied'  => $occupied ? implode(',', $occupied) : false,
            ],
            admin_url('nav-menus.php')
        ));
        exit;
    }

    /**
     * Take the restoration lock: add_option() only creates an option that does not exist yet,
     * so only one request can get it. A lock left by a request that failed expires after a minute.
     */
    private static function lock(): bool
    {
        if (add_option(self::LOCK, time(), '', false)) {
            return true;
        }

        if ((int) get_option(self::LOCK) > time() - MINUTE_IN_SECONDS) {
            return false;
        }

        delete_option(self::LOCK);

        return add_option(self::LOCK, time(), '', false);
    }

    private static function unlock(): void
    {
        delete_option(self::LOCK);
    }

    /**
     * Back to the menus: the copy is being restored by another request, or has been.
     *
     * @return never
     */
    private static function redirect_unavailable(): void
    {
        wp_safe_redirect(add_query_arg('amnesty-menu-unavailable', 1, admin_url('nav-menus.php')));
        exit;
    }

    /**
     * The menu name, or a variant of it when a menu with this name has been created since.
     */
    private static function available_name(string $name): string
    {
        $candidate = $name;
        $suffix    = 1;

        while (wp_get_nav_menu_object($candidate)) {
            /* translators: [admin] 1: menu name, 2: number */
            $candidate = sprintf(__('%1$s (restauré %2$d)', 'amnesty'), $name, $suffix++);
        }

        return $candidate;
    }

    /**
     * Recreate the items, parents before their children.
     *
     * @param array<int,array<string,mixed>> $items The items of the copy.
     */
    private static function restore_items(int $menu_id, array $items): void
    {
        usort($items, static fn ($a, $b) => $a['position'] <=> $b['position']);

        $new_ids = [];

        // A child may come before its parent: loop until no item can be added anymore.
        while ($items) {
            $remaining = [];

            foreach ($items as $item) {
                if ($item['parent'] && ! isset($new_ids[ $item['parent'] ])) {
                    $remaining[] = $item;
                    continue;
                }

                $new_id = wp_update_nav_menu_item($menu_id, 0, [
                    'menu-item-object-id'   => $item['object_id'],
                    'menu-item-object'      => $item['object'],
                    'menu-item-parent-id'   => $item['parent'] ? $new_ids[ $item['parent'] ] : 0,
                    'menu-item-position'    => $item['position'],
                    'menu-item-type'        => $item['type'],
                    'menu-item-title'       => $item['title'],
                    'menu-item-url'         => $item['url'],
                    'menu-item-description' => $item['description'],
                    'menu-item-attr-title'  => $item['attr_title'],
                    'menu-item-target'      => $item['target'],
                    'menu-item-classes'     => $item['classes'],
                    'menu-item-xfn'         => $item['xfn'],
                    'menu-item-status'      => 'publish',
                ]);

                // An item that cannot be recreated must not keep its children out of the menu.
                $new_ids[ $item['id'] ] = is_wp_error($new_id) ? 0 : $new_id;
            }

            if (count($remaining) === count($items)) {
                // Orphans (their parent is not in the copy) go to the first level, their children
                // stay under them.
                $ids     = array_column($remaining, 'id');
                $orphans = array_filter($remaining, static fn ($item) => ! in_array($item['parent'], $ids, true));

                // A cycle leaves no orphan: restore all the remaining items at the first level.
                foreach (array_keys($orphans ?: $remaining) as $key) {
                    $remaining[ $key ]['parent'] = 0;
                }
            }

            $items = $remaining;
        }
    }

    /**
     * Display the menu again where it was, unless another menu has been placed there since.
     *
     * @param array<int,string> $locations The locations of the deleted menu.
     *
     * @return array<int,string> The locations that are used by another menu.
     */
    private static function restore_locations(int $menu_id, array $locations): array
    {
        $current  = get_nav_menu_locations();
        $occupied = [];

        foreach ($locations as $location) {
            if (! empty($current[ $location ]) && wp_get_nav_menu_object($current[ $location ])) {
                $occupied[] = $location;
                continue;
            }

            $current[ $location ] = $menu_id;
        }

        set_theme_mod('nav_menu_locations', $current);

        return $occupied;
    }

    /**
     * The restoration result, and the menus that can be restored, on Appearance > Menus.
     */
    public static function render_notice(): void
    {
        $screen = get_current_screen();

        if (! $screen || 'nav-menus' !== $screen->id || ! current_user_can('edit_theme_options')) {
            return;
        }

        $registered = get_registered_nav_menus();

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (! empty($_GET['amnesty-menu-unavailable'])) {
            echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__('Ce menu est en cours de restauration ou a déjà été restauré : vérifiez la liste des menus.', 'amnesty') . '</p></div>';
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (! empty($_GET['amnesty-menu-restored'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Le menu a été restauré.', 'amnesty') . '</p>';

            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $occupied = isset($_GET['amnesty-menu-occupied']) ? explode(',', sanitize_text_field(wp_unslash($_GET['amnesty-menu-occupied']))) : [];
            $occupied = array_intersect_key($registered, array_flip($occupied));

            if ($occupied) {
                printf(
                    '<p>%s</p>',
                    /* translators: [admin] %s: list of menu locations */
                    esc_html(sprintf(__('Ces emplacements affichent désormais un autre menu et n’ont pas été modifiés : %s. Vous pouvez les réattribuer dans « Gérer les emplacements ».', 'amnesty'), implode(', ', $occupied)))
                );
            }

            echo '</div>';
        }

        $backups = self::backups();

        if (! $backups) {
            return;
        }

        echo '<div class="notice notice-info amnesty-menu-backups"><details><summary>';
        printf(
            /* translators: [admin] %d: number of deleted menus */
            esc_html(_n('%d menu supprimé récemment peut être restauré', '%d menus supprimés récemment peuvent être restaurés', count($backups), 'amnesty')),
            count($backups)
        );
        echo '</summary><p>' . esc_html__('Les menus supprimés sont conservés 30 jours, dans la limite des 10 derniers.', 'amnesty') . '</p><ul>';

        foreach ($backups as $backup) {
            $user      = get_userdata((int) $backup['deleted_by']);
            $locations = array_intersect_key($registered, array_flip($backup['locations']));

            $details = sprintf(
                /* translators: [admin] 1: date, 2: user name, 3: number of items */
                _n('supprimé le %1$s par %2$s, %3$d élément', 'supprimé le %1$s par %2$s, %3$d éléments', count($backup['items']), 'amnesty'),
                wp_date(get_option('date_format') . ' ' . get_option('time_format'), (int) $backup['deleted_at']),
                $user ? $user->display_name : __('un utilisateur inconnu', 'amnesty'),
                count($backup['items'])
            );

            if ($locations) {
                /* translators: [admin] %s: list of menu locations */
                $details .= ', ' . sprintf(__('affiché dans : %s', 'amnesty'), implode(', ', $locations));
            }

            $url = wp_nonce_url(
                add_query_arg(
                    [
                        'action' => self::RESTORE_ACTION,
                        'backup' => $backup['key'],
                    ],
                    admin_url('admin-post.php')
                ),
                self::RESTORE_ACTION . '_' . $backup['key']
            );

            printf(
                '<li><strong>%1$s</strong> (%2$s) <a class="button button-small" href="%3$s">%4$s</a></li>',
                esc_html((string) $backup['name']),
                esc_html($details),
                esc_url($url),
                esc_html__('Restaurer', 'amnesty')
            );
        }

        echo '</ul></details></div>';
    }
}

Nav_Menu_Backup::register();
