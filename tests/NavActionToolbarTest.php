<?php

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the action toolbar's label IDs (#2956). navbar.php prints the
 * toolbar once per breakpoint, which used to repeat id="action-toolbar-label".
 */
class NavActionToolbarTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        Functions\stubEscapeFunctions();
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * get_nav_action_toolbar() counts in a static, so this needs a fresh process
     * to see the first copy regardless of which tests ran before it.
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_each_toolbar_copy_has_its_own_label_id(): void
    {
        $copies = [get_nav_action_toolbar(), get_nav_action_toolbar()];

        foreach (['action-toolbar-label', 'action-toolbar-label-2'] as $i => $id) {
            $this->assertStringContainsString('<h2 id="' . $id . '" class="sr-only action-toolbar-label">', $copies[$i]);
            $this->assertStringContainsString('aria-labelledby="' . $id . '"', $copies[$i]);
        }
    }
}
