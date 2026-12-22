<?php
/**
 * Plugin Name: Rank Engine
 * Description: The one Rank Engine plugin for every WordPress site. It lets Rank Engine (1) read and update the SEO title and meta description of every public page type, in Rank Math, Yoast or, on a site without an SEO plugin, in two fields of its own that it prints in the page head; and (2) read and change the words and links inside a page's own content, one approved edit at a time: the post body, or the text of Elementor's text, heading, button, icon box, image box, icon list, accordion, toggle and tab widgets, the links of image and icon widgets, and the page's own text custom fields (ACF text fields and registered text meta that hold words for that page). It never changes layout, styling, templates or any other setting, and only for users who may edit that page. Does nothing on its own. Updates come from its GitHub releases, under Plugins like any other plugin.
 * Version: 3.2.0
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Author: Rank Engine
 * License: GPL-2.0-or-later
 * Plugin URI: https://github.com/bombadilloo/rankengine-helper
 * Update URI: https://github.com/bombadilloo/rankengine-helper
 */

if (!defined('ABSPATH')) {
    exit;
}

define('RANK_ENGINE_VERSION', '3.2.0');
define('RANK_ENGINE_REPO', 'bombadilloo/rankengine-helper');

/* ---------------------------------------------------------------- SEO title and meta description */

/** Which SEO setup this site runs: rank-math, yoast, other (unsupported: this plugin leaves SEO alone) or wordpress (none). */
function rank_engine_seo() {
    if (defined('RANK_MATH_VERSION')) {
        return 'rank-math';
    }
    if (defined('WPSEO_VERSION')) {
        return 'yoast';
    }
    if (defined('AIOSEO_VERSION') || defined('SEOPRESS_VERSION') || defined('THE_SEO_FRAMEWORK_VERSION')) {
        return 'other';
    }
    return 'wordpress';
}

/** The two meta keys holding the title and description in this setup, or null. */
function rank_engine_seo_keys() {
    switch (rank_engine_seo()) {
        case 'rank-math':
            return array('rank_math_title', 'rank_math_description');
        case 'yoast':
            return array('_yoast_wpseo_title', '_yoast_wpseo_metadesc');
        case 'wordpress':
            return array('_rank_engine_title', '_rank_engine_description');
        default:
            return null;
    }
}

/** Every public post type except media. Run late so custom types registered by themes and plugins are included. */
function rank_engine_types() {
    $types = get_post_types(array('public' => true, 'show_in_rest' => true), 'names');
    unset($types['attachment']);
    return array_values($types);
}

add_action('init', function () {
    $keys = rank_engine_seo_keys();
    if ($keys === null) {
        return;
    }
    foreach (rank_engine_types() as $type) {
        // Core REST only includes registered meta for types that support custom fields.
        add_post_type_support($type, 'custom-fields');
        foreach ($keys as $key) {
            register_post_meta($type, $key, array(
                'type'              => 'string',
                'single'            => true,
                'show_in_rest'      => true,
                'default'           => '',
                'sanitize_callback' => 'sanitize_text_field',
                // Only people who can edit this post can read or change the field through REST.
                'auth_callback'     => function ($allowed, $meta_key, $post_id) {
                    return current_user_can('edit_post', $post_id);
                },
            ));
        }
    }
}, 99);

/** On a site without an SEO plugin: the stored value for the page being viewed, or '' (meaning: WordPress's own default). */
function rank_engine_own_field($key) {
    if (rank_engine_seo() !== 'wordpress' || !is_singular()) {
        return '';
    }
    $value = get_post_meta(get_queried_object_id(), $key, true);
    return is_string($value) ? trim($value) : '';
}

// Themes with title-tag support (nearly all current themes).
add_filter('pre_get_document_title', function ($title) {
    $custom = rank_engine_own_field('_rank_engine_title');
    return $custom !== '' ? esc_html($custom) : $title;
}, 20);

// Older themes that still call wp_title().
add_filter('wp_title', function ($title) {
    $custom = rank_engine_own_field('_rank_engine_title');
    return $custom !== '' ? esc_html($custom) : $title;
}, 20);

add_action('wp_head', function () {
    $description = rank_engine_own_field('_rank_engine_description');
    if ($description !== '') {
        echo '<meta name="description" content="' . esc_attr($description) . '" />' . "\n";
    }
}, 1);

/* ---------------------------------------------------------------- Words and links inside page content */

/**
 * The Elementor widget settings offered as fields: widget => setting => [format, label]. A setting ending in [] is a
 * repeater; its items' sub-settings are listed instead. Formats: html (running text), inline (a short label), url.
 * Nothing else in an Elementor page is ever read or written by this plugin.
 */
function rank_engine_content_widgets() {
    $box = array(
        'title_text'       => array('inline', 'Box title'),
        'description_text' => array('inline', 'Box text'),
        'link.url'         => array('url', 'Box link'),
    );
    $items = array('tabs[]' => array(
        'tab_title'   => array('inline', 'Item title'),
        'tab_content' => array('html', 'Item text'),
    ));
    return array(
        'text-editor' => array('editor' => array('html', 'Text')),
        'heading'     => array('title' => array('inline', 'Heading'), 'link.url' => array('url', 'Heading link')),
        'button'      => array('text' => array('inline', 'Button'), 'link.url' => array('url', 'Button link')),
        'icon-box'    => $box,
        'image-box'   => $box,
        'image'       => array('link.url' => array('url', 'Image link')),
        'icon'        => array('link.url' => array('url', 'Icon link')),
        'icon-list'   => array('icon_list[]' => array(
            'text'     => array('inline', 'List item'),
            'link.url' => array('url', 'List item link'),
        )),
        'accordion'   => $items,
        'toggle'      => $items,
        'tabs'        => $items,
    );
}

/** Read `link.url` style paths from a settings array. */
function rank_engine_content_get($settings, $path) {
    $value = $settings;
    foreach (explode('.', $path) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return null;
        }
        $value = $value[$part];
    }
    return is_string($value) ? $value : null;
}

function rank_engine_content_put($settings, $path, $new) {
    $parts = explode('.', $path);
    $head = array_shift($parts);
    if (!$parts) {
        $settings[$head] = $new;
        return $settings;
    }
    $settings[$head] = rank_engine_content_put(isset($settings[$head]) && is_array($settings[$head]) ? $settings[$head] : array(), implode('.', $parts), $new);
    return $settings;
}

/** True when a dynamic tag fills this setting: its text is not the page's own. */
function rank_engine_content_dynamic($settings, $path) {
    $top = explode('.', $path)[0];
    return !empty($settings['__dynamic__']) && is_array($settings['__dynamic__']) && !empty($settings['__dynamic__'][$top]);
}

/** Collect the offered fields of an Elementor element tree, in page order. */
function rank_engine_content_collect($elements, &$out) {
    $widgets = rank_engine_content_widgets();
    foreach ($elements as $el) {
        if (!is_array($el)) {
            continue;
        }
        $type = isset($el['widgetType']) ? $el['widgetType'] : '';
        $id = isset($el['id']) ? (string) $el['id'] : '';
        $settings = isset($el['settings']) && is_array($el['settings']) ? $el['settings'] : array();
        if ($id !== '' && preg_match('/^[a-z0-9]+$/i', $id) && isset($el['elType']) && $el['elType'] === 'widget' && isset($widgets[$type])) {
            foreach ($widgets[$type] as $setting => $spec) {
                if (substr($setting, -2) === '[]') {
                    $repeater = substr($setting, 0, -2);
                    if (empty($settings[$repeater]) || !is_array($settings[$repeater]) || rank_engine_content_dynamic($settings, $repeater)) {
                        continue;
                    }
                    foreach ($settings[$repeater] as $item) {
                        $item_id = is_array($item) && isset($item['_id']) ? (string) $item['_id'] : '';
                        if ($item_id === '' || !preg_match('/^[a-z0-9]+$/i', $item_id)) {
                            continue;
                        }
                        foreach ($spec as $sub => $sub_spec) {
                            $value = rank_engine_content_get($item, $sub);
                            if ($value === null || ($sub_spec[0] === 'url' && $value === '') || rank_engine_content_dynamic($item, $sub)) {
                                continue;
                            }
                            $out[] = array('key' => "$id/{$repeater}[{$item_id}]/$sub", 'label' => $sub_spec[1], 'format' => $sub_spec[0], 'value' => $value);
                        }
                    }
                    continue;
                }
                $value = rank_engine_content_get($settings, $setting);
                if ($value === null || ($spec[0] === 'url' && $value === '') || rank_engine_content_dynamic($settings, $setting)) {
                    continue;
                }
                $out[] = array('key' => "$id/$setting", 'label' => $spec[1], 'format' => $spec[0], 'value' => $value);
            }
        }
        if (!empty($el['elements']) && is_array($el['elements'])) {
            rank_engine_content_collect($el['elements'], $out);
        }
    }
}

/** Set one field in the tree (by element id and setting path); $done collects the keys that were set. */
function rank_engine_content_set($elements, $changes, &$done) {
    foreach ($elements as $i => $el) {
        if (!is_array($el)) {
            continue;
        }
        $id = isset($el['id']) ? (string) $el['id'] : '';
        if ($id !== '' && isset($changes[$id])) {
            foreach ($changes[$id] as $c) {
                $settings = isset($el['settings']) && is_array($el['settings']) ? $el['settings'] : array();
                if ($c['repeater'] === null) {
                    $settings = rank_engine_content_put($settings, $c['path'], $c['value']);
                    $done[] = $c['key'];
                } elseif (isset($settings[$c['repeater']]) && is_array($settings[$c['repeater']])) {
                    foreach ($settings[$c['repeater']] as $n => $item) {
                        if (is_array($item) && isset($item['_id']) && (string) $item['_id'] === $c['item']) {
                            $settings[$c['repeater']][$n] = rank_engine_content_put($item, $c['path'], $c['value']);
                            $done[] = $c['key'];
                        }
                    }
                }
                $el['settings'] = $settings;
            }
            $elements[$i] = $el;
        }
        if (!empty($el['elements']) && is_array($el['elements'])) {
            $elements[$i]['elements'] = rank_engine_content_set($el['elements'], $changes, $done);
        }
    }
    return $elements;
}

function rank_engine_content_is_elementor($id) {
    return get_post_meta($id, '_elementor_edit_mode', true) === 'builder' && get_post_meta($id, '_elementor_data', true) !== '';
}

function rank_engine_content_tree($id) {
    $raw = get_post_meta($id, '_elementor_data', true);
    if (is_array($raw)) {
        return $raw;
    }
    $tree = json_decode((string) $raw, true);
    return is_array($tree) ? $tree : null;
}

/* ---------------------------------------------------------------- The page's own text custom fields (3.1) */

/** Key prefixes never offered: SEO plugins, page builders, translation, caching and this plugin's own fields. */
function rank_engine_meta_denied($key) {
    return (bool) preg_match('/^(rank_math|rank_engine|yoast|wpseo|aioseo|seopress|_|elementor|wp_|wpml|icl_|pll_|jet_|et_|fusion|brizy|bricks|oxygen|ct_|vc_|tve|thrive|litespeed|rocket|amp|cmplz|classic|footnotes|enclosure)/i', $key);
}

/** Words a reader would see: at least three words with letters, not an address, a code, JSON or serialized data. */
function rank_engine_meta_is_prose($value) {
    $text = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags($value)));
    if (strlen($text) < 20 || substr_count($text, ' ') < 2 || !preg_match('/\p{L}{2,}/u', $text)) {
        return false;
    }
    if (preg_match('#^(https?://|www\.|/|\{|\[|[aOsibd]:\d)#i', $text) || is_serialized($value)) {
        return false;
    }
    return true;
}

/**
 * The page's own text custom fields, as fields keyed `meta:<name>`: one value per key, not protected, and either an ACF
 * field of type text, textarea or WYSIWYG, or post meta the theme or a plugin registered as a single string. Only values
 * that read as words are offered. A value with HTML tags is format html (it may hold links); plain text is format text
 * (words only: Rank Engine never puts markup into it). Settings, numbers, addresses, choices and hidden fields are never
 * offered, and nothing else of the post's meta is read or written.
 */
function rank_engine_content_meta($post) {
    $registered = array_merge(get_registered_meta_keys('post', ''), get_registered_meta_keys('post', $post->post_type));
    $acf = function_exists('get_field_object');
    $out = array();
    foreach (get_post_meta($post->ID) as $key => $values) {
        $key = (string) $key;
        if (!is_array($values) || count($values) !== 1 || !preg_match('/^[a-z0-9][a-z0-9_-]{0,100}$/i', $key) || rank_engine_meta_denied($key) || is_protected_meta($key, 'post')) {
            continue;
        }
        $value = $values[0];
        if (!is_string($value) || !rank_engine_meta_is_prose($value)) {
            continue;
        }
        $label = null;
        $field = $acf ? get_field_object($key, $post->ID, false, false) : false;
        if (is_array($field) && isset($field['type'])) {
            if (!in_array($field['type'], array('text', 'textarea', 'wysiwyg'), true)) {
                continue;
            }
            $label = isset($field['label']) && is_string($field['label']) && $field['label'] !== '' ? $field['label'] : null;
        } elseif (!isset($registered[$key]) || (isset($registered[$key]['type']) && $registered[$key]['type'] !== 'string') || (isset($registered[$key]['single']) && !$registered[$key]['single'])) {
            continue;
        }
        if ($label === null) {
            $label = ucfirst(trim(preg_replace('/[_-]+/', ' ', $key)));
        }
        $out[] = array('key' => "meta:$key", 'label' => $label, 'format' => preg_match('/<[a-z][^>]*>/i', $value) ? 'html' : 'text', 'value' => $value);
    }
    return $out;
}

/** The page's fields: Elementor's widget texts or the post body as one field, then its own text custom fields. WP_Error when unreadable. */
function rank_engine_content_fields($id) {
    $meta = rank_engine_content_meta(get_post($id));
    if (rank_engine_content_is_elementor($id)) {
        $tree = rank_engine_content_tree($id);
        if ($tree === null) {
            return new WP_Error('rank_engine_unreadable', 'The Elementor data of this page cannot be read.', array('status' => 422));
        }
        $out = array();
        rank_engine_content_collect($tree, $out);
        return array('builder' => 'elementor', 'fields' => array_merge($out, $meta));
    }
    return array('builder' => null, 'fields' => array_merge(array(array(
        'key' => 'post_content', 'label' => 'Page content', 'format' => 'html', 'value' => (string) get_post_field('post_content', $id, 'raw'),
    )), $meta));
}

function rank_engine_content_post($request) {
    $id = (int) $request['id'];
    $post = get_post($id);
    if (!$post || $post->post_type === 'elementor_library' || $post->post_type === 'attachment' || $post->post_type === 'revision') {
        return new WP_Error('rank_engine_not_found', 'No such page.', array('status' => 404));
    }
    return $post;
}

function rank_engine_content_respond($post) {
    $fields = rank_engine_content_fields($post->ID);
    if (is_wp_error($fields)) {
        return $fields;
    }
    return array('id' => $post->ID, 'type' => $post->post_type, 'builder' => $fields['builder'], 'fields' => $fields['fields'], 'modified' => $post->post_modified_gmt);
}

/** Empty the caches that would keep showing the old text: Elementor's element cache and CSS, and common page caches. */
function rank_engine_content_purge($id) {
    delete_post_meta($id, '_elementor_element_cache');
    if (class_exists('\Elementor\Core\Files\CSS\Post')) {
        try {
            \Elementor\Core\Files\CSS\Post::create($id)->delete();
        } catch (\Throwable $e) {
            // a CSS file that cannot be removed is rebuilt on the next visit anyway
        }
    }
    clean_post_cache($id);
    if (function_exists('rocket_clean_post')) {
        rocket_clean_post($id);
    }
    if (function_exists('w3tc_flush_post')) {
        w3tc_flush_post($id);
    }
    if (function_exists('wpsc_delete_post_cache')) {
        wpsc_delete_post_cache($id);
    }
    do_action('litespeed_purge_post', $id);
}

/**
 * Apply changes [{key, expected, value}] only if every field still holds the value whose SHA-256 is `expected`.
 * Nothing is written on any mismatch. Returns the fields as read back after saving.
 */
function rank_engine_content_write($request) {
    $post = rank_engine_content_post($request);
    if (is_wp_error($post)) {
        return $post;
    }
    $changes = $request->get_param('changes');
    if (!is_array($changes) || !$changes || count($changes) > 50) {
        return new WP_Error('rank_engine_invalid', 'Send 1 to 50 changes.', array('status' => 400));
    }
    $current = rank_engine_content_fields($post->ID);
    if (is_wp_error($current)) {
        return $current;
    }
    $by_key = array();
    foreach ($current['fields'] as $f) {
        $by_key[$f['key']] = $f;
    }
    $elementor = $current['builder'] === 'elementor';
    if ($elementor && !defined('ELEMENTOR_VERSION')) {
        return new WP_Error('rank_engine_no_elementor', 'This page is built with Elementor, which is not active, so it is left alone.', array('status' => 409));
    }
    $plan = array();
    $body = null;
    $meta = array();
    foreach ($changes as $c) {
        $key = is_array($c) && isset($c['key']) ? (string) $c['key'] : '';
        $value = is_array($c) && isset($c['value']) && is_string($c['value']) ? $c['value'] : null;
        $expected = is_array($c) && isset($c['expected']) ? (string) $c['expected'] : '';
        if (!isset($by_key[$key]) || $value === null) {
            return new WP_Error('rank_engine_unknown_field', "Not a field this page offers: $key", array('status' => 422));
        }
        if (!hash_equals(hash('sha256', $by_key[$key]['value']), $expected)) {
            return new WP_Error('rank_engine_conflict', "The page changed since it was read: $key", array('status' => 409, 'key' => $key));
        }
        $format = $by_key[$key]['format'];
        if ($format === 'url' && !preg_match('#^(https?://|/)#i', $value)) {
            return new WP_Error('rank_engine_invalid', 'A link must be a web address.', array('status' => 422));
        }
        if ($format !== 'url' && $format !== 'text' && !current_user_can('unfiltered_html') && wp_kses_post($value) !== $value) {
            return new WP_Error('rank_engine_filtered', 'WordPress would filter this text for this user, so it was not saved. Use an Administrator account.', array('status' => 422));
        }
        if (strpos($key, 'meta:') === 0) {
            if ($format === 'text' && preg_match('/[<>]/', $value)) {
                return new WP_Error('rank_engine_invalid', 'This field holds plain text: no HTML.', array('status' => 422));
            }
            $meta[substr($key, 5)] = $value;
            continue;
        }
        if (!$elementor) {
            $body = $value;
            continue;
        }
        if (!preg_match('#^([a-z0-9]+)/(?:([a-z_]+)\[([a-z0-9]+)\]/)?([a-z_]+(?:\.url)?)$#i', $key, $m)) {
            return new WP_Error('rank_engine_unknown_field', "Not a field this page offers: $key", array('status' => 422));
        }
        $plan[$m[1]][] = array('key' => $key, 'repeater' => $m[2] !== '' ? $m[2] : null, 'item' => $m[3], 'path' => $m[4], 'value' => $value);
    }

    if ($elementor && $plan) {
        $tree = rank_engine_content_tree($post->ID);
        $done = array();
        $tree = rank_engine_content_set($tree, $plan, $done);
        if (count($done) !== count($changes) - count($meta)) {
            return new WP_Error('rank_engine_conflict', 'A field could not be found in the page any more.', array('status' => 409));
        }
        $json = wp_json_encode($tree);
        if (!is_string($json)) {
            return new WP_Error('rank_engine_invalid', 'The changed page could not be encoded.', array('status' => 500));
        }
        update_post_meta($post->ID, '_elementor_data', wp_slash($json));
        // Elementor's own text copy in post_content (used by search and feeds), when this Elementor version offers it.
        if (isset(\Elementor\Plugin::$instance->db) && method_exists(\Elementor\Plugin::$instance->db, 'save_plain_text')) {
            try {
                \Elementor\Plugin::$instance->db->save_plain_text($post->ID);
            } catch (\Throwable $e) {
                // the copy is not what visitors see; the page itself is saved
            }
        } else {
            wp_update_post(array('ID' => $post->ID)); // updates the modified time and lets cache plugins purge the page
        }
    } elseif ($body !== null) {
        $saved = wp_update_post(wp_slash(array('ID' => $post->ID, 'post_content' => $body)), true);
        if (is_wp_error($saved)) {
            return new WP_Error('rank_engine_rejected', $saved->get_error_message(), array('status' => 422));
        }
    }
    if ($meta) {
        foreach ($meta as $name => $value) {
            update_post_meta($post->ID, $name, wp_slash($value));
        }
        if ($body === null && !$plan) {
            wp_update_post(array('ID' => $post->ID)); // updates the modified time and lets cache plugins purge the page
        }
    }
    rank_engine_content_purge($post->ID);
    do_action('rank_engine_content_saved', $post->ID, $request->get_param('run_id'));
    return rank_engine_content_respond(get_post($post->ID));
}

add_action('rest_api_init', function () {
    $can_edit = function ($request) {
        return current_user_can('edit_post', (int) $request['id']);
    };
    register_rest_route('rank-engine/v1', '/status', array(
        'methods'             => 'GET',
        'permission_callback' => function () {
            return current_user_can('edit_posts');
        },
        'callback'            => function () {
            return array(
                'plugin'    => 'rank-engine',
                'helper'    => rank_engine_seo(),
                'version'   => RANK_ENGINE_VERSION,
                'types'     => rank_engine_types(),
                'content'   => true,
                'elementor' => defined('ELEMENTOR_VERSION') ? ELEMENTOR_VERSION : null,
                'widgets'   => array_keys(rank_engine_content_widgets()),
                'meta'      => true,
            );
        },
    ));
    register_rest_route('rank-engine/v1', '/content/(?P<id>\d+)', array(
        array(
            'methods'             => 'GET',
            'permission_callback' => $can_edit,
            'callback'            => function ($request) {
                $post = rank_engine_content_post($request);
                return is_wp_error($post) ? $post : rank_engine_content_respond($post);
            },
        ),
        array(
            'methods'             => 'POST',
            'permission_callback' => $can_edit,
            'callback'            => 'rank_engine_content_write',
        ),
    ));
});

/* ---------------------------------------------------------------- Updates from GitHub releases (3.2) */

/**
 * The latest release of this plugin on GitHub: version and package (the release's rank-engine.zip), or null. Cached
 * for 6 hours (1 hour after a failed check). Only a package under this repository's own release downloads is used.
 * No site address is sent: the request carries a plain user agent.
 */
function rank_engine_release() {
    $cached = get_site_transient('rank_engine_release');
    if (is_array($cached)) {
        return $cached ? $cached : null;
    }
    $release = array();
    $res = wp_remote_get('https://api.github.com/repos/' . RANK_ENGINE_REPO . '/releases/latest', array(
        'timeout'    => 10,
        'user-agent' => 'rank-engine-updater',
        'headers'    => array('Accept' => 'application/vnd.github+json'),
    ));
    if (!is_wp_error($res) && (int) wp_remote_retrieve_response_code($res) === 200) {
        $body = json_decode(wp_remote_retrieve_body($res), true);
        $version = is_array($body) && isset($body['tag_name']) ? ltrim((string) $body['tag_name'], 'v') : '';
        $package = '';
        $assets = is_array($body) && isset($body['assets']) && is_array($body['assets']) ? $body['assets'] : array();
        foreach ($assets as $asset) {
            if (is_array($asset) && isset($asset['name'], $asset['browser_download_url']) && $asset['name'] === 'rank-engine.zip') {
                $package = (string) $asset['browser_download_url'];
            }
        }
        $prefix = 'https://github.com/' . RANK_ENGINE_REPO . '/releases/download/';
        if (preg_match('/^\d+\.\d+\.\d+$/', $version) && strpos($package, $prefix) === 0) {
            $release = array(
                'version' => $version,
                'package' => $package,
                'url'     => 'https://github.com/' . RANK_ENGINE_REPO,
                'notes'   => isset($body['body']) && is_string($body['body']) ? $body['body'] : '',
            );
        }
    }
    set_site_transient('rank_engine_release', $release, $release ? 6 * HOUR_IN_SECONDS : HOUR_IN_SECONDS);
    return $release ? $release : null;
}

// WordPress 5.8+: plugins whose Update URI is on github.com ask this filter, never wordpress.org.
add_filter('update_plugins_github.com', function ($update, $plugin_data, $plugin_file) {
    if ($plugin_file !== plugin_basename(__FILE__)) {
        return $update;
    }
    $release = rank_engine_release();
    if (!$release) {
        return $update;
    }
    return array(
        'slug'         => dirname(plugin_basename(__FILE__)),
        'version'      => $release['version'],
        'url'          => $release['url'],
        'package'      => $release['package'],
        'requires'     => '5.8',
        'requires_php' => '7.4',
    );
}, 10, 3);

// "View details" in the plugin list: what the latest release changes.
add_filter('plugins_api', function ($result, $action, $args) {
    if ($action !== 'plugin_information' || !is_object($args) || !isset($args->slug) || $args->slug !== dirname(plugin_basename(__FILE__))) {
        return $result;
    }
    $release = rank_engine_release();
    if (!$release) {
        return $result;
    }
    return (object) array(
        'name'          => 'Rank Engine',
        'slug'          => dirname(plugin_basename(__FILE__)),
        'version'       => $release['version'],
        'author'        => 'Rank Engine',
        'homepage'      => $release['url'],
        'download_link' => $release['package'],
        'requires'      => '5.8',
        'requires_php'  => '7.4',
        'sections'      => array(
            'description' => '<p>Lets Rank Engine read and update SEO titles and descriptions, and the words and links inside page content, one approved change at a time.</p>',
            'changelog'   => wpautop(esc_html($release['notes'])),
        ),
    );
}, 20, 3);

// "Check again" on Dashboard → Updates, and a finished update, look at GitHub afresh.
add_action('delete_site_transient_update_plugins', function () {
    delete_site_transient('rank_engine_release');
});
add_action('upgrader_process_complete', function () {
    delete_site_transient('rank_engine_release');
});
