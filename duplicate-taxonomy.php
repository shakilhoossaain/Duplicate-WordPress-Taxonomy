<?php

/**
 * Plugin Name: Duplicate Taxonomy
 * Description: Duplicate any taxonomy term along with its meta fields.
 * Version: 1.0.0
 * Author: Shakil Hossain
 */

if (!defined('ABSPATH')) {
    exit;
}

final class Duplicate_Taxonomy_Term
{

    public function __construct()
    {
        add_action('admin_init', [$this, 'register_row_actions']);
        add_action('admin_init', [$this, 'process_duplicate']);
        add_action('admin_notices', [$this, 'show_admin_notice']);
    }

    /**
     * Attach the "Duplicate" link to all visible taxonomies
     */
    public function register_row_actions(): void
    {
        $taxonomies = get_taxonomies(['show_ui' => true], 'names');
        foreach ($taxonomies as $taxonomy) {
            add_filter("{$taxonomy}_row_actions", [$this, 'add_duplicate_link'], 10, 2);
        }
    }

    /**
     * Add the duplicate link in the term row actions
     */
    public function add_duplicate_link(array $actions, object $term): array
    {
        if (empty($term->term_id) || empty($term->taxonomy)) {
            return $actions;
        }

        if (!current_user_can('manage_categories')) {
            return $actions;
        }

        $duplicate_url = wp_nonce_url(
            add_query_arg([
                'action'   => 'duplicate_term',
                'taxonomy' => $term->taxonomy,
                'term_id'  => $term->term_id,
            ], admin_url('edit-tags.php')),
            'duplicate_term_' . $term->term_id
        );

        $actions['duplicate'] = sprintf(
            '<a href="%s" style="color:#0073aa;">Duplicate</a>',
            esc_url($duplicate_url)
        );

        return $actions;
    }

    /**
     * Process the duplication request
     */
    public function process_duplicate(): void
    {
        if (!isset($_GET['action'], $_GET['term_id'], $_GET['taxonomy']) || $_GET['action'] !== 'duplicate_term') {
            return;
        }

        $term_id  = intval($_GET['term_id']);
        $taxonomy = sanitize_text_field($_GET['taxonomy']);

        if (!wp_verify_nonce($_GET['_wpnonce'], 'duplicate_term_' . $term_id)) {
            wp_die('Security check failed.');
        }

        $term = get_term($term_id, $taxonomy);
        if (!$term || is_wp_error($term)) {
            wp_die('Invalid term.');
        }

        $new_term = wp_insert_term(
            $term->name . ' (Copy)',
            $taxonomy,
            [
                'slug'        => wp_unique_term_slug($term->slug . '-copy', $term),
                'description' => $term->description,
                'parent'      => $term->parent,
            ]
        );

        if (is_wp_error($new_term)) {
            wp_die('Error duplicating term.');
        }

        $new_term_id = $new_term['term_id'];

        $this->duplicate_term_meta($term_id, $new_term_id);

        // Set admin notice flag
        add_option('duplicate_term_success', $taxonomy);

        // Redirect to avoid duplicate action
        wp_safe_redirect(admin_url('edit-tags.php?taxonomy=' . $taxonomy));
        exit;
    }

    /**
     * Duplicate all term meta from the original term to the new term
     */
    private function duplicate_term_meta(int $source_term_id, int $target_term_id): void
    {
        global $wpdb;

        $metas = $wpdb->get_results($wpdb->prepare(
            "SELECT meta_key, meta_value FROM {$wpdb->termmeta} WHERE term_id = %d",
            $source_term_id
        ));

        foreach ($metas as $meta) {
            add_term_meta($target_term_id, $meta->meta_key, maybe_unserialize($meta->meta_value));
        }
    }

    /**
     * Show an admin notice after successful duplication
     */
    public function show_admin_notice(): void
    {
        $taxonomy = get_option('duplicate_term_success');
        if ($taxonomy) {
            echo '<div class="notice notice-success is-dismissible">';
            echo '<p>Term duplicated successfully.</p>';
            echo '</div>';
            delete_option('duplicate_term_success');
        }
    }
}

new Duplicate_Taxonomy_Term();
