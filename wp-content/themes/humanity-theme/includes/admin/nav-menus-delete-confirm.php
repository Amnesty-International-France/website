<?php

declare(strict_types=1);

/**
 * Asks for an explicit confirmation before a menu, or items of a menu, are deleted
 * on the Appearance > Menus screen (AIF-505).
 *
 * @package Amnesty\Admin
 */

add_action('admin_enqueue_scripts', 'amnesty_nav_menus_delete_confirm');

/**
 * Enqueue the deletion confirmations on the menus screen.
 *
 * @param string $hook The current admin page.
 *
 * @return void
 */
function amnesty_nav_menus_delete_confirm(string $hook): void
{
    if ('nav-menus.php' !== $hook) {
        return;
    }

    $registered = get_registered_nav_menus();
    $locations  = [];

    foreach (get_nav_menu_locations() as $location => $menu_id) {
        if (! $menu_id || ! isset($registered[ $location ])) {
            continue;
        }

        $locations[ (int) $menu_id ][] = $registered[ $location ];
    }

    wp_enqueue_script(
        'amnesty-nav-menus-delete-confirm',
        get_template_directory_uri() . '/js/nav-menus-delete-confirm.js',
        [ 'nav-menu' ],
        wp_get_theme()->get('Version'),
        true
    );

    wp_add_inline_style(
        'nav-menus',
        '.amnesty-menu-delete-dialog{max-width:520px;padding:16px 24px;border:0;box-shadow:0 3px 30px rgba(0,0,0,.2)}'
        . '.amnesty-menu-delete-dialog::backdrop{background:rgba(0,0,0,.6)}'
        . '.amnesty-menu-delete-dialog h2{margin-top:0}'
        . '.amnesty-menu-delete-warning{color:#b32d2e;font-weight:600}'
        . '.amnesty-menu-delete-dialog ul{list-style:disc;padding-left:20px}'
        . '.amnesty-menu-delete-dialog label{display:block;margin-bottom:6px}'
        . '.amnesty-menu-delete-dialog input{width:100%}'
        . '.amnesty-menu-delete-actions{display:flex;justify-content:flex-end;gap:8px;margin-bottom:0}'
        . '.amnesty-menu-delete-submit.button-primary{background:#b32d2e;border-color:#b32d2e}'
        . '.amnesty-menu-delete-submit.button-primary:hover,.amnesty-menu-delete-submit.button-primary:focus{background:#8a2424;border-color:#8a2424}'
        // Keep "Delete Menu" away from "Save Menu", at the other end of the footer.
        . '.nav-menus-php #nav-menu-footer .delete-action{margin-left:auto;margin-right:0}'
        . '.nav-menus-php #nav-menu-footer .menu-delete{display:inline-flex;align-items:center;gap:2px}'
        . '.nav-menus-php #nav-menu-footer .menu-delete::before{content:"\f182";font:normal 18px/1 dashicons}'
        . '.amnesty-menu-backups summary{padding:8px 0;cursor:pointer;font-weight:600}'
        . '.amnesty-menu-backups li .button{margin-left:6px;vertical-align:middle}'
    );

    wp_localize_script(
        'amnesty-nav-menus-delete-confirm',
        'amnestyNavMenusDeleteConfirm',
        [
            'locations' => $locations,
            'i18n'      => [
                /* translators: [admin] %s: menu name */
                'menuTitle'       => __('Supprimer le menu « %s » ?', 'amnesty'),
                'menuWarning'     => __('Le menu entier et tous ses éléments seront supprimés, et il disparaîtra immédiatement du site. Il pourra être restauré depuis cet écran pendant 30 jours, dans la limite des 10 derniers menus supprimés.', 'amnesty'),
                'menuLocations'   => __('Ce menu est affiché sur le site à ces emplacements, qui seront vides :', 'amnesty'),
                /* translators: [admin] %s: menu name */
                'menuTypeName'    => __('Pour confirmer, saisissez le nom du menu : %s', 'amnesty'),
                'menuSubmit'      => __('Supprimer le menu', 'amnesty'),
                'cancel'          => __('Annuler', 'amnesty'),
                /* translators: [admin] %s: menu item title */
                'itemConfirm'     => __('Retirer l’élément « %s » du menu ?', 'amnesty'),
                /* translators: [admin] %d: number of sub-items */
                'itemChildren'    => __('Ses %d sous-éléments remonteront d’un niveau.', 'amnesty'),
                'itemOneChild'    => __('Son sous-élément remontera d’un niveau.', 'amnesty'),
                /* translators: [admin] %d: number of selected menu items */
                'bulkConfirm'     => __('Retirer les %d éléments sélectionnés du menu ?', 'amnesty'),
                'saveReminder'    => __('La suppression ne sera effective qu’après « Enregistrer le menu ».', 'amnesty'),
            ],
        ]
    );
}
