<?php

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

/**
 * Tests for proud_shortcode(), the [widget] shortcode (issue #3057).
 *
 * SiteOrigin escapes a link URL field with esc_link_url(), so a
 * [widget widget_name="SearchBox"] saved there reaches the shortcode parser as
 * widget_name=&quot;SearchBox&quot;. That name isn't a registered widget, and
 * the old unguarded array lookup logged an "Undefined array key" warning on
 * every render. Unknown names must now be silent for visitors.
 */
class ProudShortcodeTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        if (!function_exists('proud_shortcode')) {
            require_once __DIR__ . '/../modules/proud-widget/proud-widgets.php';
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();

        Functions\when('shortcode_atts')->alias(
            fn($pairs, $atts) => array_merge($pairs, array_intersect_key((array) $atts, $pairs))
        );

        global $wp_widget_factory;
        $wp_widget_factory = new stdClass();
        $wp_widget_factory->widgets = ['SearchBox' => new stdClass(), 'ProudEmbed' => new stdClass()];
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Run the shortcode and fail if PHP raises any warning or notice.
     */
    private function runWithoutWarnings(array $atts): string
    {
        $errors = [];
        set_error_handler(function ($no, $str) use (&$errors) {
            $errors[] = $str;
            return true;
        });
        try {
            $out = proud_shortcode($atts);
        } finally {
            restore_error_handler();
        }
        $this->assertSame([], $errors, 'proud_shortcode() raised PHP errors');
        return $out;
    }

    public function test_registered_widget_renders_through_the_widget(): void
    {
        Functions\expect('the_widget')
            ->once()
            ->with('SearchBox', [], ['widget_id' => 'arbitrary-instance-searchbox'])
            ->andReturnUsing(function () {
                echo '<form>search</form>';
            });

        $this->assertSame('<form>search</form>', $this->runWithoutWarnings(['widget_name' => 'SearchBox']));
    }

    public function test_unknown_widget_returns_empty_string_for_visitors(): void
    {
        Functions\when('current_user_can')->justReturn(false);
        Functions\expect('the_widget')->never();

        $this->assertSame('', $this->runWithoutWarnings(['widget_name' => 'Nope']));
    }

    public function test_entity_encoded_name_returns_empty_string_without_warning(): void
    {
        Functions\when('current_user_can')->justReturn(false);
        Functions\expect('the_widget')->never();

        $this->assertSame('', $this->runWithoutWarnings(['widget_name' => '&quot;SearchBox&quot;']));
    }

    public function test_unknown_widget_shows_message_to_editors(): void
    {
        Functions\when('current_user_can')->alias(fn($cap) => 'edit_posts' === $cap);
        Functions\expect('the_widget')->never();

        $out = $this->runWithoutWarnings(['widget_name' => 'Nope']);

        $this->assertStringContainsString('<strong>Nope</strong>', $out);
        $this->assertStringContainsString('Widget class not found', $out);
    }

    public function test_editor_message_escapes_the_name(): void
    {
        Functions\when('current_user_can')->justReturn(true);
        Functions\when('esc_html')->alias(fn($t) => htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8', false));

        $out = $this->runWithoutWarnings(['widget_name' => '<script>alert(1)</script>']);

        $this->assertStringNotContainsString('<script>', $out);
        $this->assertStringContainsString('&lt;script&gt;', $out);
    }

    public function test_missing_widget_name_returns_empty_string_for_visitors(): void
    {
        Functions\when('current_user_can')->justReturn(false);
        Functions\expect('the_widget')->never();

        $this->assertSame('', $this->runWithoutWarnings([]));
    }

    public function test_missing_widget_name_shows_message_to_editors(): void
    {
        Functions\when('current_user_can')->justReturn(true);
        Functions\expect('the_widget')->never();

        $this->assertStringContainsString('Widget class not found', $this->runWithoutWarnings([]));
    }

    public function test_ampersand_entities_are_decoded_in_the_instance(): void
    {
        Functions\expect('the_widget')
            ->once()
            ->with('SearchBox', ['placeholder' => 'a&b'], ['widget_id' => 'arbitrary-instance-searchbox']);

        $this->runWithoutWarnings(['widget_name' => 'SearchBox', 'placeholder' => 'a&amp;b']);
    }

    public function test_undeclared_and_positional_keys_are_dropped(): void
    {
        global $wp_widget_factory;
        $widget = new stdClass();
        $widget->settings = ['title' => [], 'placeholder' => []];
        $wp_widget_factory->widgets['SearchBox'] = $widget;

        Functions\expect('the_widget')
            ->once()
            ->with('SearchBox', ['placeholder' => 'hi'], ['widget_id' => 'arbitrary-instance-searchbox']);

        $this->runWithoutWarnings([
            'widget_name' => 'SearchBox',
            'placeholder' => 'hi',
            'evil'        => 'x',
            0             => 'positional',
        ]);
    }

    public function test_registered_but_not_allowed_widget_is_empty_for_visitors(): void
    {
        Functions\when('current_user_can')->justReturn(false);
        Functions\expect('the_widget')->never();

        $this->assertSame('', $this->runWithoutWarnings(['widget_name' => 'ProudEmbed', 'text' => 'hi']));
    }

    public function test_registered_but_not_allowed_widget_shows_message_to_editors(): void
    {
        Functions\when('current_user_can')->alias(fn($cap) => 'edit_posts' === $cap);
        Functions\expect('the_widget')->never();

        $out = $this->runWithoutWarnings(['widget_name' => 'ProudEmbed']);

        $this->assertStringContainsString('<strong>ProudEmbed</strong>', $out);
        $this->assertStringContainsString("can't be used in the [widget] shortcode", $out);
        $this->assertStringNotContainsString('Widget class not found', $out);
    }

    public function test_allowed_filter_can_add_a_widget(): void
    {
        Functions\when('apply_filters')->alias(
            fn($tag, $value) => 'proud_widget_shortcode_allowed' === $tag ? array_merge($value, ['ProudEmbed']) : $value
        );
        Functions\expect('the_widget')
            ->once()
            ->with('ProudEmbed', ['text' => 'hi'], ['widget_id' => 'arbitrary-instance-proudembed'])
            ->andReturnUsing(function () {
                echo 'embed';
            });

        $this->assertSame('embed', $this->runWithoutWarnings(['widget_name' => 'ProudEmbed', 'text' => 'hi']));
    }
}
