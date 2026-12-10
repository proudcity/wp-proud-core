<?php

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

/**
 * Tests for proudcity_wpmf_fix_remote_video_filename() in
 * plugin_override/wp-media-folder/proud-wp-media-folder.php (issue #3046).
 *
 * Uses a real temp uploads directory so rename() is exercised for real.
 */
class WpMediaFolderRemoteVideoTest extends TestCase
{
    private string $base;
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();

        $this->base = sys_get_temp_dir() . '/wpmf-3046-' . uniqid();
        $this->dir  = $this->base . '/wpmf_remote_video';
        mkdir( $this->dir, 0777, true );

        $base = $this->base;
        Functions\when( 'wp_upload_dir' )->alias( static fn() => array( 'basedir' => $base ) );
        Functions\when( 'wp_normalize_path' )->alias( static fn( $p ) => str_replace( '\\', '/', $p ) );
        Functions\when( 'get_posts' )->justReturn( array() );
    }

    public function test_noop_when_recorded_path_is_dangling_symlink(): void
    {
        $recorded = $this->record( 'wpmf_remote_video/my-video-abcd1234.jpg' );
        file_put_contents( $this->dir . '/my-video.jpg', 'img' );
        symlink( $this->base . '/nowhere.jpg', $recorded );

        proudcity_wpmf_fix_remote_video_filename( 5 );

        $this->assertTrue( is_link( $recorded ) );
        $this->assertFileExists( $this->dir . '/my-video.jpg' );
        unlink( $recorded );
    }

    public function test_renames_percent_encoded_raw_file_for_non_ascii_title(): void
    {
        $recorded = $this->record( 'wpmf_remote_video/psy-gangnam-styleeab095-m-v-580bd1a6.jpg' );
        file_put_contents( $this->dir . '/psy-gangnam-style%ea%b0%95-m-v.jpg', 'img' );

        proudcity_wpmf_fix_remote_video_filename( 5 );

        $this->assertFileExists( $recorded );
        $this->assertFileDoesNotExist( $this->dir . '/psy-gangnam-style%ea%b0%95-m-v.jpg' );
    }

    public function test_copies_raw_file_owned_by_another_attachment(): void
    {
        $recorded = $this->record( 'wpmf_remote_video/my-video-abcd1234.jpg' );
        file_put_contents( $this->dir . '/my-video.jpg', 'img' );
        $query = null;
        Functions\when( 'get_posts' )->alias(
            static function ( $args ) use ( &$query ) {
                $query = $args;
                return array( 9 );
            }
        );

        proudcity_wpmf_fix_remote_video_filename( 5 );

        $this->assertFileExists( $recorded );
        $this->assertFileExists( $this->dir . '/my-video.jpg' );
        $this->assertSame( 'wpmf_remote_video/my-video.jpg', $query['meta_value'] );
        $this->assertSame( array( 5 ), $query['exclude'] );
    }

    protected function tearDown(): void
    {
        foreach ( glob( $this->dir . '/*' ) ?: array() as $f ) {
            unlink( $f );
        }
        @rmdir( $this->dir );
        @rmdir( $this->base );
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Stage the recorded attachment path and return its absolute path.
     */
    private function record( string $relative ): string
    {
        $absolute = $this->base . '/' . $relative;
        Functions\when( 'get_post_meta' )->justReturn( $relative );
        Functions\when( 'get_attached_file' )->justReturn( $absolute );
        return $absolute;
    }

    public function test_renames_raw_file_to_suffixed_recorded_name(): void
    {
        $recorded = $this->record( 'wpmf_remote_video/my-video-abcd1234.jpg' );
        file_put_contents( $this->dir . '/my-video.jpg', 'img' );

        proudcity_wpmf_fix_remote_video_filename( 5 );

        $this->assertFileExists( $recorded );
        $this->assertFileDoesNotExist( $this->dir . '/my-video.jpg' );
    }

    public function test_renames_raw_file_to_prefixed_recorded_name(): void
    {
        $recorded = $this->record( 'wpmf_remote_video/abcd1234-my-video.jpg' );
        file_put_contents( $this->dir . '/my-video.jpg', 'img' );

        proudcity_wpmf_fix_remote_video_filename( 5 );

        $this->assertFileExists( $recorded );
        $this->assertFileDoesNotExist( $this->dir . '/my-video.jpg' );
    }

    public function test_renames_dot_ext_file_for_unnamed_file(): void
    {
        $recorded = $this->record( 'wpmf_remote_video/unnamed-file.jpg' );
        file_put_contents( $this->dir . '/.jpg', 'img' );

        proudcity_wpmf_fix_remote_video_filename( 5 );

        $this->assertFileExists( $recorded );
        $this->assertFileDoesNotExist( $this->dir . '/.jpg' );
    }

    public function test_renames_dot_ext_file_for_hashed_unnamed_file(): void
    {
        $recorded = $this->record( 'wpmf_remote_video/unnamed-file-abcd1234.jpg' );
        file_put_contents( $this->dir . '/.jpg', 'img' );

        proudcity_wpmf_fix_remote_video_filename( 5 );

        $this->assertFileExists( $recorded );
        $this->assertFileDoesNotExist( $this->dir . '/.jpg' );
    }

    public function test_noop_when_recorded_file_exists(): void
    {
        $recorded = $this->record( 'wpmf_remote_video/my-video-abcd1234.jpg' );
        file_put_contents( $recorded, 'recorded' );
        file_put_contents( $this->dir . '/my-video.jpg', 'raw' );

        proudcity_wpmf_fix_remote_video_filename( 5 );

        $this->assertSame( 'recorded', file_get_contents( $recorded ) );
        $this->assertFileExists( $this->dir . '/my-video.jpg' );
    }

    public function test_noop_for_other_directories(): void
    {
        mkdir( $this->base . '/2026', 0777, true );
        $recorded = $this->record( '2026/photo-abcd1234.jpg' );
        file_put_contents( $this->base . '/2026/photo.jpg', 'raw' );

        proudcity_wpmf_fix_remote_video_filename( 5 );

        $this->assertFileDoesNotExist( $recorded );
        $this->assertFileExists( $this->base . '/2026/photo.jpg' );
        unlink( $this->base . '/2026/photo.jpg' );
        rmdir( $this->base . '/2026' );
    }

    public function test_rejects_traversal_in_recorded_path(): void
    {
        $recorded = $this->record( 'wpmf_remote_video/../evil-abcd1234.jpg' );
        file_put_contents( $this->base . '/evil.jpg', 'raw' );

        proudcity_wpmf_fix_remote_video_filename( 5 );

        $this->assertFileDoesNotExist( $recorded );
        $this->assertFileExists( $this->base . '/evil.jpg' );
        unlink( $this->base . '/evil.jpg' );
    }

    public function test_rejects_nested_directory(): void
    {
        mkdir( $this->dir . '/sub', 0777, true );
        $recorded = $this->record( 'wpmf_remote_video/sub/my-video-abcd1234.jpg' );
        file_put_contents( $this->dir . '/sub/my-video.jpg', 'raw' );

        proudcity_wpmf_fix_remote_video_filename( 5 );

        $this->assertFileDoesNotExist( $recorded );
        unlink( $this->dir . '/sub/my-video.jpg' );
        rmdir( $this->dir . '/sub' );
    }

    public function test_noop_when_no_candidate_exists(): void
    {
        $recorded = $this->record( 'wpmf_remote_video/my-video-abcd1234.jpg' );
        file_put_contents( $this->dir . '/other.jpg', 'raw' );

        proudcity_wpmf_fix_remote_video_filename( 5 );

        $this->assertFileDoesNotExist( $recorded );
        $this->assertFileExists( $this->dir . '/other.jpg' );
    }
}
