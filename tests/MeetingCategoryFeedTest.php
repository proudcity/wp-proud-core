<?php

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

/**
 * Tests for proud_meeting_category_feed_query(). See wp-proudcity#3061.
 */
class MeetingCategoryFeedTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        Functions\when('add_action')->justReturn(true);
        Functions\when('current_time')->justReturn('2027-01-15');
        require_once __DIR__ . '/../plugin_override/wordpress-faq-manager/proud-wordpress-faq-manager.php';
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    private function query(array $flags = [])
    {
        $flags += ['main' => true, 'feed' => true, 'comments' => false, 'tax' => 'meeting-taxonomy'];

        return new class ($flags) {
            // What the FAQ plugin leaves behind.
            public array $vars = ['post_type' => ['post', 'question']];

            public function __construct(private array $flags) {}
            public function is_main_query() { return $this->flags['main']; }
            public function is_feed() { return $this->flags['feed']; }
            public function is_comment_feed() { return $this->flags['comments']; }
            public function is_tax($taxonomy) { return $taxonomy === $this->flags['tax']; }
            public function set($key, $value) { $this->vars[$key] = $value; }
        };
    }

    public function test_category_feed_lists_upcoming_meetings_soonest_first(): void
    {
        $query = $this->query();
        proud_meeting_category_feed_query($query);

        $this->assertSame('meeting', $query->vars['post_type']);
        $this->assertSame(10, $query->vars['posts_per_rss']);
        $this->assertSame(['meta_value', 'ASC', 'datetime'], [$query->vars['orderby'], $query->vars['order'], $query->vars['meta_key']]);
        $this->assertSame(
            ['key' => 'datetime', 'value' => '2027-01-15', 'compare' => '>=', 'type' => 'DATETIME'],
            $query->vars['meta_query'][0]
        );
    }

    public function test_other_queries_are_left_alone(): void
    {
        foreach ([['main' => false], ['feed' => false], ['comments' => true], ['tax' => 'category'], ['tax' => null]] as $flags) {
            $query = $this->query($flags);
            proud_meeting_category_feed_query($query);
            $this->assertSame(['post_type' => ['post', 'question']], $query->vars, json_encode($flags));
        }
    }
}
