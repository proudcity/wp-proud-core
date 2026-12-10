<?php

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

/**
 * Tests for proudcity_reject_oversized_images() and
 * proudcity_log_attachment_without_gcs_copy() in
 * plugin_override/wp-stateless/proud-wp-stateless.php (issue #3047).
 */
class StatelessUploadGuardTest extends TestCase
{
    /** @var string[] */
    private array $logged = array();

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();

        $this->logged = array();
        $logged       = &$this->logged;
        Functions\when( 'error_log' )->alias( static function ( $line ) use ( &$logged ) {
            $logged[] = $line;
            return true;
        } );
        Functions\when( '_wp_image_editor_choose' )->justReturn( 'WP_Image_Editor_GD' );
        Functions\when( 'wp_getimagesize' )->alias( static fn( $f ) => false );
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    private function imageSize( int $w, int $h, string $mime = 'image/jpeg' ): void
    {
        Functions\when( 'wp_getimagesize' )->justReturn( array( $w, $h, 2, '', 'mime' => $mime ) );
    }

    private function upload(): array
    {
        return array( 'name' => 'a.jpg', 'type' => 'image/jpeg', 'tmp_name' => '/tmp/php123', 'error' => 0, 'size' => 100 );
    }

    public function test_image_over_default_cap_is_rejected_with_plain_text(): void
    {
        $this->imageSize( 9000, 6000 );

        $result = proudcity_reject_oversized_images( $this->upload() );

        $this->assertSame(
            'This image is 9000 by 6000 pixels (54 megapixels). The largest we can process is 25 megapixels. Resize it (for example to 5000 pixels on the long side) and upload again.',
            $result['error']
        );
        $this->assertSame( strip_tags( $result['error'] ), $result['error'], 'No HTML in message.' );
    }

    public function test_image_under_cap_passes(): void
    {
        $this->imageSize( 5000, 4000 );

        $result = proudcity_reject_oversized_images( $this->upload() );

        $this->assertSame( 0, $result['error'] );
    }

    public function test_image_exactly_at_cap_passes(): void
    {
        $this->imageSize( 5000, 5000 );

        $result = proudcity_reject_oversized_images( $this->upload() );

        $this->assertSame( 0, $result['error'] );
    }

    public function test_image_just_over_cap_reports_more_than_the_cap(): void
    {
        $this->imageSize( 5001, 5000 );

        $result = proudcity_reject_oversized_images( $this->upload() );

        $this->assertStringContainsString( '(26 megapixels)', $result['error'] );
    }

    public function test_non_image_passes_through(): void
    {
        // wp_getimagesize() returns false for a PDF.
        $file = $this->upload();
        $file['type'] = 'application/pdf';

        $this->assertSame( $file, proudcity_reject_oversized_images( $file ) );
    }

    public function test_image_type_gd_does_not_decode_passes(): void
    {
        $this->imageSize( 9000, 6000, 'image/svg+xml' );

        $result = proudcity_reject_oversized_images( $this->upload() );

        $this->assertSame( 0, $result['error'] );
    }

    public function test_existing_error_is_preserved(): void
    {
        $this->imageSize( 9000, 6000 );
        $file          = $this->upload();
        $file['error'] = 'Earlier problem.';

        $this->assertSame( 'Earlier problem.', proudcity_reject_oversized_images( $file )['error'] );
    }

    public function test_imagick_editor_bypasses_cap(): void
    {
        Functions\when( '_wp_image_editor_choose' )->justReturn( 'WP_Image_Editor_Imagick' );
        $this->imageSize( 9000, 6000 );

        $result = proudcity_reject_oversized_images( $this->upload() );

        $this->assertSame( 0, $result['error'] );
    }

    public function test_filter_overrides_cap(): void
    {
        Functions\when( 'apply_filters' )->alias( static function ( $tag, $value ) {
            return 'proudcity_max_upload_megapixels' === $tag ? 60 : $value;
        } );
        $this->imageSize( 9000, 6000 );

        $result = proudcity_reject_oversized_images( $this->upload() );

        $this->assertSame( 0, $result['error'] );
    }

    public function test_filter_returning_zero_disables_cap(): void
    {
        Functions\when( 'apply_filters' )->alias( static function ( $tag, $value ) {
            return 'proudcity_max_upload_megapixels' === $tag ? 0 : $value;
        } );
        $this->imageSize( 20000, 20000 );

        $this->assertSame( 0, proudcity_reject_oversized_images( $this->upload() )['error'] );
    }

    // -- Fix 3 ---------------------------------------------------------------

    private function stageAttachment( int $id, int $age_seconds, $cloud, string $file = '2026/12/a.pdf' ): void
    {
        Functions\when( 'has_filter' )->justReturn( true );
        Functions\when( 'get_post_field' )->justReturn( gmdate( 'Y-m-d H:i:s', time() - $age_seconds ) );
        Functions\when( 'get_post_meta' )->justReturn( $file );
        Functions\when( 'apply_filters' )->alias( static fn( $tag, $value ) => 'wp_stateless_get_file' === $tag ? $cloud : $value );
    }

    public function test_logs_one_line_for_new_attachment_with_empty_name(): void
    {
        $this->stageAttachment( 7001, 30, array( 'name' => '' ) );

        $data = array( 'file' => '2026/12/a.pdf' );
        $this->assertSame( $data, proudcity_log_attachment_without_gcs_copy( $data, 7001 ) );
        // Same attachment again in the same request must not log twice.
        proudcity_log_attachment_without_gcs_copy( $data, 7001 );

        $this->assertCount( 1, $this->logged );
        $this->assertStringStartsWith( 'proud-stateless: attachment 7001 has no GCS copy after upload (file=2026/12/a.pdf, pod=', $this->logged[0] );
    }

    public function test_no_log_when_name_present(): void
    {
        $this->stageAttachment( 7002, 30, array( 'name' => '2026/12/a.pdf' ) );

        proudcity_log_attachment_without_gcs_copy( array(), 7002 );

        $this->assertSame( array(), $this->logged );
    }

    public function test_no_log_for_old_attachment(): void
    {
        $this->stageAttachment( 7003, 3600, array( 'name' => '' ) );

        proudcity_log_attachment_without_gcs_copy( array(), 7003 );

        $this->assertSame( array(), $this->logged );
    }

    public function test_no_log_when_stateless_not_hooked(): void
    {
        $this->stageAttachment( 7004, 30, array() );
        Functions\when( 'has_filter' )->justReturn( false );

        proudcity_log_attachment_without_gcs_copy( array(), 7004 );

        $this->assertSame( array(), $this->logged );
    }

    public function test_control_characters_in_path_are_stripped(): void
    {
        $this->stageAttachment( 7005, 30, array(), "2026/12/a\nforged line.pdf" );

        proudcity_log_attachment_without_gcs_copy( array(), 7005 );

        $this->assertCount( 1, $this->logged );
        $this->assertStringNotContainsString( "\n", $this->logged[0] );
    }
}

