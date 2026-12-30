<?php

/**
 * @author ProudCity
 */

require_once plugin_dir_path(__FILE__) . 'widget-base.class.php';
require_once plugin_dir_path(__FILE__) . 'widgets/icon-link/icon-link-widget.class.php';
require_once plugin_dir_path(__FILE__) . 'widgets/cta-widget/cta-button-widget.class.php';
require_once plugin_dir_path(__FILE__) . 'widgets/subtitle/subtitle-widget.class.php';
require_once plugin_dir_path(__FILE__) . 'widgets/teaser-list/teaser-list-widget.class.php';
require_once plugin_dir_path(__FILE__) . 'widgets/font-size/font-size-widget.class.php';
require_once plugin_dir_path(__FILE__) . 'widgets/share-links/share-links-widget.class.php';
require_once plugin_dir_path(__FILE__) . 'widgets/social-links/social-links-widget.class.php';
require_once plugin_dir_path(__FILE__) . 'widgets/social-facebook/social-facebook-widget.class.php';
require_once plugin_dir_path(__FILE__) . 'widgets/social-twitter/social-twitter-widget.class.php';
require_once plugin_dir_path(__FILE__) . 'widgets/google-translate/google-translate-widget.class.php';
require_once plugin_dir_path(__FILE__) . 'widgets/logo/logo-widget.class.php';
require_once plugin_dir_path(__FILE__) . 'widgets/main-menu-list/main-menu-list-widget.class.php';
require_once plugin_dir_path(__FILE__) . 'widgets/icon-set/icon-set.class.php';
require_once plugin_dir_path(__FILE__) . 'widgets/image-set/image-set.class.php';
require_once plugin_dir_path(__FILE__) . 'widgets/jumbotron-header/jumbotron-header.class.php';
require_once plugin_dir_path(__FILE__) . 'widgets/submenu/submenu-widget.class.php';
require_once plugin_dir_path(__FILE__) . 'widgets/page-title/page-title-widget.class.php';
require_once plugin_dir_path(__FILE__) . 'widgets/contact-submenu/contact-submenu-widget.class.php';
require_once plugin_dir_path(__FILE__) . 'widgets/contact-block/contact-block-widget.class.php';
require_once plugin_dir_path(__FILE__) . 'widgets/gravity-form/gravity-form-widget.class.php';
require_once plugin_dir_path(__FILE__) . 'widgets/proudscore-widget/proudscore-widget.class.php';
require_once plugin_dir_path(__FILE__) . 'widgets/text-card/text-card.class.php';
require_once plugin_dir_path(__FILE__) . 'widgets/powered-by/powered-by.class.php';
require_once plugin_dir_path(__FILE__) . 'widgets/document/document-widget.class.php';
require_once plugin_dir_path(__FILE__) . 'widgets/fullcalendar/fullcalendar-widget.class.php';
require_once plugin_dir_path(__FILE__) . 'widgets/meeting-calendar/meeting-calendar-widget.class.php';
require_once plugin_dir_path(__FILE__) . 'widgets/embed/embed-widget.class.php';
require_once plugin_dir_path(__FILE__) . 'widgets/breadcrumb/breadcrumb.class.php';
require_once plugin_dir_path(__FILE__) . 'widgets/hr/hr.class.php';

/**
 * Converts shortcode into widget if its a proud widget
 *
 * Only widgets allowed by the `proud_widget_shortcode_allowed` filter render
 * here (default: SearchBox). The shortcode runs for whoever views the page, so
 * there is no reliable author to check capabilities against, and kses on save
 * doesn't stop attribute breakout in a widget that prints a value raw.
 *
 * Allowed widgets with an empty or non-array `settings` receive every
 * string-keyed attribute. Anyone extending the filter must check that widget's
 * output escaping first.
 */
function proud_shortcode($atts)
{

    global $wp_widget_factory;

    extract(shortcode_atts(array(
        'widget_name' => FALSE
    ), $atts));

    $widget_name = esc_html($widget_name);

    if (!empty($widget_name) && isset($wp_widget_factory->widgets[$widget_name])) {
        $allowed = (array) apply_filters('proud_widget_shortcode_allowed', ['SearchBox']);

        if (!in_array($widget_name, $allowed, true)) {
            // Registered but not allowed: only editors are told, visitors see nothing.
            if (current_user_can('edit_posts')) {
                return '<p>' . sprintf(__("%s can't be used in the [widget] shortcode."), '<strong>' . $widget_name . '</strong>') . '</p>';
            }
            return '';
        }

        // Only pass the widget's own settings: no widget_name, no positional keys.
        $instance = is_array($atts) ? $atts : [];
        unset($instance['widget_name']);
        $instance = array_filter($instance, 'is_string', ARRAY_FILTER_USE_KEY);
        $declared = $wp_widget_factory->widgets[$widget_name]->settings ?? [];
        if (!empty($declared) && is_array($declared)) {
            $instance = array_intersect_key($instance, $declared);
        }
        $instance = str_ireplace("&amp;", '&', $instance);
        ob_start();
        // Print widget
        the_widget($widget_name, $instance, array('widget_id' => 'arbitrary-instance-' . strtolower($widget_name)));
        $output = ob_get_contents();
        ob_end_clean();
        return $output;
    }

    // Unknown widget: only editors are told, visitors see nothing.
    if (current_user_can('edit_posts')) {
        return '<p>' . sprintf(__("%s: Widget class not found. Make sure this widget exists and the class name is correct"), '<strong>' . $widget_name . '</strong>') . '</p>';
    }

    return '';
}

// Add shortcode
add_shortcode('widget', 'proud_shortcode');
