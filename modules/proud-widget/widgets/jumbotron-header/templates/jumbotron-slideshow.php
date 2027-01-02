<?php
// The key is missing (or '') when the widget was saved without slides.
$instance['slideshow'] = is_array( $instance['slideshow'] ?? null ) ? $instance['slideshow'] : [];
$slide_count = count( $instance['slideshow'] );
// blogname is stored entity-encoded; decode so esc_attr() encodes it exactly once.
$site_name   = trim( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
$carousel_label = '' !== $site_name
    /* translators: %s: site name */
    ? sprintf( __( '%s highlights', 'wp-proud-core' ), $site_name )
    : __( 'Highlights', 'wp-proud-core' );
?>
<div id="<?php print $random_id ?>" class="carousel slide jumbotron-slideshow" data-ride="carousel" role="region" aria-roledescription="<?php echo esc_attr__( 'carousel', 'wp-proud-core' ); ?>" aria-label="<?php echo esc_attr( $carousel_label ); ?>"><!-- wp-proud-core/modules/proud-widget/widgets/jumbotron-header/templates/jumbotron-slideshow.php -->
    <button type="button" class="carousel-pause-toggle" hidden
            data-label-pause="<?php echo esc_attr__( 'Pause slideshow', 'wp-proud-core' ); ?>"
            data-label-play="<?php echo esc_attr__( 'Play slideshow', 'wp-proud-core' ); ?>">
        <span class="fa fa-pause" aria-hidden="true"></span>
        <span class="sr-only"><?php echo esc_html__( 'Pause slideshow', 'wp-proud-core' ); ?></span>
    </button>
    <!-- Indicators -->
    <ol class="carousel-indicators">
        <?php $slide_number = 0; ?>
        <?php foreach ($instance['slideshow'] as $key => $slide) : ?>
            <?php $slide_number++; ?>
            <li data-target="#<?php print $random_id ?>" data-slide-to="<?php echo $slide_number - 1 ?>" class="<?php echo $slide_number === 1 ? ' active' : '' ?>">
                <button type="button" class="carousel-indicator-button"<?php echo $slide_number === 1 ? ' aria-current="true"' : '' ?>>
                    <span class="sr-only"><?php echo esc_html( sprintf( __( 'Slide %1$d of %2$d', 'wp-proud-core' ), $slide_number, $slide_count ) ); ?></span>
                </button>
            </li>
        <?php endforeach; ?>
    </ol>

    
    <!-- Wrapper for slides -->
    <div class="carousel-inner">
        <?php $slide_number = 0; ?>
        <?php foreach ($instance['slideshow'] as $key => $slide) : ?>
            <?php $slide_number++; ?>
            <div id="<?php print $random_id ?>-<?php echo $slide_number - 1 ?>" class="item<?php echo $slide_number === 1 ? ' active' : '' ?>" role="group" aria-roledescription="<?php echo esc_attr__( 'slide', 'wp-proud-core' ); ?>" aria-label="<?php echo esc_attr( sprintf( __( '%1$d of %2$d', 'wp-proud-core' ), $slide_number, $slide_count ) ); ?>">
                <div class="jumbo-header jumbotron-header-container">
                    <div class="<?php print implode(' ', $classes) ?>" style="<?php print implode('', $arr_styles) ?>">
                        <?php if (!empty($slide['resp_img'])) {
                            Proud\Core\print_responsive_image($slide['resp_img'], $resp_img_classes);
                        } ?>
                        <div class="container">
                            <div class="row">
                                <div class="<?php echo $jumbotron_col_classes; ?>" style="float:none;margin-left:auto;margin-right:auto;text-align:center;">
                                    <div class="jumbotron-bg">
                                        <div class="jumbotron-bg-mask"></div>
                                        <div class="carousel-caption-jumbotron">
                                            <?php if (!empty($slide['slide_title'])) : ?>
                                                <h2 class="h1"><?php print \Proud\Core\esc_widget_title($slide['slide_title']); ?></h2>
                                            <?php endif; ?>
                                            <?php if (!empty($slide['description'])) : ?>
                                                <p class="lead"><?php print \Proud\Core\esc_widget_title($slide['description']); ?></p>
                                            <?php endif; ?>
                                            <?php if (!empty($slide['link_url'])) : ?>
                                                <a class="btn btn-primary" href="<?php print \Proud\Core\esc_link_url($slide['link_url']); ?>"><?php print \Proud\Core\esc_widget_title($slide['link_title'] ?? ''); ?></a>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Controls -->
    <a class="left carousel-control" href="#<?php print $random_id ?>" role="button" data-slide="prev">
        <span class="fa fa-chevron-left" aria-hidden="true"></span>
        <span class="sr-only"><?php echo esc_html__( 'Previous', 'wp-proud-core' ); ?></span>
    </a>
    <a class="right carousel-control" href="#<?php print $random_id ?>" role="button" data-slide="next">
        <span class="fa fa-chevron-right" aria-hidden="true"></span>
        <span class="sr-only"><?php echo esc_html__( 'Next', 'wp-proud-core' ); ?></span>
    </a>
</div>
