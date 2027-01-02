<?php

/**
 * Deregister widgets provided by the wordpress-faq-manager plugin.
 *
 * We keep the plugin untouched so standard installs retain full widget support,
 * but the ProudCity platform does not expose these widgets to editors.
 *
 * @since  2026.03.27
 * @author Curtis <curtis@proudcity.com>
 *
 * @uses unregister_widget() Unregisters a previously registered widget
 */
function proud_deregister_faq_manager_widgets()
{
    unregister_widget('Search_FAQ_Widget');
    unregister_widget('Random_FAQ_Widget');
    unregister_widget('Recent_FAQ_Widget');
    unregister_widget('Topics_FAQ_Widget');
    unregister_widget('Cloud_FAQ_Widget');
}
add_action('widgets_init', 'proud_deregister_faq_manager_widgets', 20);

/**
 * List upcoming meetings in meeting category feeds (/meeting-taxonomy/<slug>/feed/).
 *
 * FAQ Manager up to 2.0.4.4 sets every main feed query to posts and FAQs,
 * so these feeds never matched a meeting. This runs after it (priority 20) and
 * uses the same order and limit as wp-proud-meeting's feed-meeting.php.
 *
 * @see https://github.com/proudcity/wp-proudcity/issues/3061
 *
 * @param WP_Query $query
 */
function proud_meeting_category_feed_query($query)
{
    if (! $query->is_main_query() || ! $query->is_feed() || $query->is_comment_feed() || ! $query->is_tax('meeting-taxonomy')) {
        return;
    }

    $query->set('post_type', 'meeting');
    // Feeds ignore posts_per_page.
    $query->set('posts_per_rss', 10);
    $query->set('meta_key', 'datetime');
    $query->set('meta_type', 'DATETIME');
    $query->set('orderby', 'meta_value');
    $query->set('order', 'ASC');
    $query->set('meta_query', array(
        array(
            'key'     => 'datetime',
            // Site time: with UTC, this evening's meeting would drop out early.
            'value'   => current_time('Y-m-d'),
            'compare' => '>=',
            'type'    => 'DATETIME',
        ),
    ));
}
add_action('pre_get_posts', 'proud_meeting_category_feed_query', 20);
