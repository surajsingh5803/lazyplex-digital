<?php
/**
 * Plugin Name: Lazy Plex Unified Brand
 * Description: Brings lazyplex.com into the same visual family as digital.lazyplex.com while preserving WordPress and Elementor content, WooCommerce, forms and URL structure.
 * Version: 2.0.8
 * Author: Lazy Plex
 * License: GPL-2.0-or-later
 */

if (!defined('ABSPATH')) { exit; }

/** Don't create a second header on purpose-built Elementor Canvas pages. */
function lp_brand_use_shared_shell() {
    if (is_admin() || is_feed() || is_404()) return false;
    return !is_page(array('coaching'));
}

add_action('wp_enqueue_scripts', function () {
    if (is_admin()) return;
    // Request the same licensed font families directly rather than waiting for
    // the shared stylesheet's nested @import to be downloaded and parsed.
    wp_enqueue_style(
        'lazyplex-brand-fonts',
        'https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap',
        array(),
        null,
        'all'
    );
    wp_enqueue_style(
        'lazyplex-unified-brand',
        plugins_url('assets/lazyplex-unified.css', __FILE__),
        array('lazyplex-brand-fonts'),
        '2.0.8',
        'all'
    );
}, 60);

// Only the verified native corporate homepage uses system typography in its
// authored content. Fail open if its identity, native markup or editor changes.
function lp_brand_is_native_corporate_home() {
    if (is_admin() || is_customize_preview() || !is_front_page() || 407 !== (int) get_queried_object_id()) return false;
    if ('builder' === get_post_meta(407, '_elementor_edit_mode', true)) return false;
    $content = get_post_field('post_content', 407);
    return is_string($content)
        && false !== strpos($content, '<!-- wp:html -->')
        && false !== strpos($content, 'class="lpco"')
        && false === stripos($content, 'elementor-element');
}

add_action('wp_enqueue_scripts', function () {
    if (!lp_brand_is_native_corporate_home()) return;
    wp_dequeue_style('elementor-gf-spacegrotesk');
    wp_dequeue_style('elementor-gf-inter');
}, PHP_INT_MAX);

// Elementor also emits these font styles after the enqueue hook. Suppress
// only their final tags on the same verified native page; retain all other
// CSS, scripts, pages, and the direct shared brand fonts.
add_filter('style_loader_tag', function ($tag, $handle) {
    if (lp_brand_is_native_corporate_home() &&
        in_array($handle, array('elementor-gf-spacegrotesk', 'elementor-gf-inter'), true)) {
        return '';
    }
    return $tag;
}, PHP_INT_MAX, 2);

// This asset is copied to staging together with the media library. Resolve
// its exact versioned filename from the current site's attachment; never
// force a cross-site request from a staging preview.
function lp_brand_logo_url() {
    $url = wp_get_attachment_url(800);
    $path = $url ? wp_parse_url($url, PHP_URL_PATH) : '';
    if (is_string($path) && 'lazyplex-brand-logo-781eb44a.webp' === wp_basename($path)) {
        return $url;
    }
    return 'https://digital.lazyplex.com/assets/lazyplex-logo.webp';
}

/** Assigned WordPress menus are the single source of truth. */
function lp_brand_render_menu($location, $id, $class) {
    wp_nav_menu(array(
        'theme_location' => $location,
        'container' => false,
        'menu_id' => $id,
        'menu_class' => $class,
        'fallback_cb' => false,
        'depth' => 2,
    ));
}

add_action('wp_body_open', function () {
    if (!lp_brand_use_shared_shell()) return;
    ?>
    <a class="lpbrand-skip" href="#lpbrand-content-start">Skip to main content</a>
    <header class="lpbrand-header" role="banner">
      <div class="lpbrand-container lpbrand-nav">
        <a class="lpbrand-wordmark" href="<?php echo esc_url(home_url('/')); ?>" aria-label="Lazy Plex — Business · Technology · Innovation — home">
          <span class="lpbrand-mark"><img width="42" height="42" alt="Lazy Plex" loading="eager" decoding="async" src="<?php echo esc_url(lp_brand_logo_url()); ?>"></span>
          <span class="lpbrand-name">LAZY PLEX <small>BUSINESS · TECHNOLOGY · INNOVATION</small></span>
        </a>
        <nav class="lpbrand-desktop" aria-label="Main navigation">
          <?php lp_brand_render_menu('menu-1', 'lpbrand-corporate-nav', 'lpbrand-menu'); ?>
        </nav>
        <details class="lpbrand-mobile" aria-label="Mobile navigation">
          <summary aria-label="Menu"><span></span><span></span><span></span><b>Menu</b></summary>
          <nav aria-label="Mobile site menu">
            <?php lp_brand_render_menu('menu-1', 'lpbrand-mobile-nav', 'lpbrand-menu'); ?>
          </nav>
        </details>
      </div>
    </header>
    <span id="lpbrand-content-start" tabindex="-1" class="lpbrand-skip-target"></span>
    <?php
}, 5);

add_action('wp_footer', function () {
    if (!lp_brand_use_shared_shell()) return;
    ?>
    <footer class="lpbrand-footer" role="contentinfo">
      <div class="lpbrand-container lpbrand-footer-intro">
        <a href="<?php echo esc_url(home_url('/')); ?>" aria-label="Lazy Plex home"><strong>LAZY PLEX<span>.</span></strong></a>
        <p>Business. Technology. Innovation. Find marketing services, business software and mobile products in development across our three divisions.</p>
      </div>
      <nav class="lpbrand-container lpbrand-footer-nav" aria-label="Footer navigation">
        <?php lp_brand_render_menu('menu-2', 'lpbrand-corporate-footer', 'lpbrand-footer-menu'); ?>
      </nav>
      <div class="lpbrand-container lpbrand-bottom">
        <span>© <?php echo esc_html(gmdate('Y')); ?> Lazy Plex. All rights reserved.</span>
        <span><a href="mailto:plexlazy@gmail.com">plexlazy@gmail.com</a> · <a href="tel:+917257919567">+91 72579 19567</a></span>
      </div>
    </footer>
    <?php
}, 85);

/** Add a context class so the overrides never affect WP Admin. */
add_filter('body_class', function($classes) {
    $classes[] = lp_brand_use_shared_shell() ? 'lpbrand-has-shell' : 'lpbrand-standalone';
    return $classes;
});

/** Ensure Hello Elementor does not emit a redundant H1 on authored parent-brand pages. */
add_filter('hello_elementor_page_title', function($show) {
    if (is_front_page() || is_page(array('industries','healthcare','software','about-new','about','solutions','get-customers','convert','automate','measure','services','pricing','growth-consultancy','real-estate','education','ecommerce','beauty-wellness','hospitality','manufacturing-b2b','professional-services','startups-smes','labs','insights','contact','leadership','our-approach','businesses','products','luma-circuit','partnerships','product-support','privacy-policy'))) return false;
    return $show;
}, 99);

/** Remove automatic Jetpack sharing and likes at source, including logged-in visitors. */
add_filter('sharing_show', '__return_false', PHP_INT_MAX);
add_filter('jetpack_likes_enabled', '__return_false', PHP_INT_MAX);
add_action('wp', function () {
    remove_filter('the_content', 'sharing_display', 19);
    remove_filter('the_excerpt', 'sharing_display', 19);
    // Remove registered Jetpack Likes callbacks without constructing or reinitialising Jetpack.
    global $wp_filter;
    foreach (array('the_content', 'the_excerpt') as $hook) {
        if (empty($wp_filter[$hook]) || !($wp_filter[$hook] instanceof WP_Hook)) continue;
        foreach ($wp_filter[$hook]->callbacks as $priority => $callbacks) {
            foreach ($callbacks as $callback) {
                $fn = $callback['function'];
                if (!is_array($fn) || count($fn) !== 2 || $fn[1] !== 'post_likes') continue;
                $class = is_object($fn[0]) ? get_class($fn[0]) : $fn[0];
                if (is_string($class) && is_a($class, 'Jetpack_Likes', true)) {
                    remove_filter($hook, $fn, $priority);
                }
            }
        }
    }
}, 99);
add_filter('render_block', function($content, $block) {
    if (!is_admin() && in_array($block['blockName'] ?? '', array('jetpack/sharing-buttons', 'jetpack/likes'), true)) return '';
    return $content;
}, 99, 2);


/** Authored corporate and privacy layouts span the full viewport, not the theme content box. */
function lp_brand_fullbleed_page() {
    return is_page(array(407,411,406,591,49,157,622,623,624,625,626,627,628,3));
}
add_filter('body_class', function($classes) {
    if (lp_brand_fullbleed_page()) $classes[] = 'lpbrand-fullbleed';
    return $classes;
}, 100);
/** Add a targeted class to the first authored hero, without changing the saved page content. */
add_filter('the_content', function($content) {
    if (!lp_brand_fullbleed_page() || !is_main_query() || !in_the_loop()) return $content;
    if (!class_exists('WP_HTML_Tag_Processor')) return $content;
    $processor = new WP_HTML_Tag_Processor($content);
    if ($processor->next_tag(array('tag_name' => 'SECTION'))) {
        $processor->add_class('lp-corporate-edge-hero');
        return $processor->get_updated_html();
    }
    return $content;
}, 8);
