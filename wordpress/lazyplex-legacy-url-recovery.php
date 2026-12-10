<?php
/**
 * Plugin Name: Lazy Plex Legacy URL Recovery
 * Description: Exact permanent redirects for verified historical corporate URLs; no catch-all redirects.
 * Version: 1.0.0
 * Author: Lazy Plex
 */
if (!defined('ABSPATH')) exit;
add_action('template_redirect',function(){
 if (is_admin() || strtolower((string)wp_parse_url(home_url('/'),PHP_URL_HOST)) !== 'lazyplex.com' || !in_array($_SERVER['REQUEST_METHOD']??'GET',['GET','HEAD'],true)) return;
 $path=untrailingslashit((string)wp_parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH));
 $map=[
 '/seo-service'=>'https://digital.lazyplex.com/services/search-engine-optimisation/',
 '/lazy-plex-seo-services'=>'https://digital.lazyplex.com/services/search-engine-optimisation/',
 '/lazy-plex-paid-ads-services-google-meta-youtube'=>'https://digital.lazyplex.com/services/',
 '/lazy-plex-website-design-development'=>'https://digital.lazyplex.com/services/website-development/',
 '/lazy-plex-ai-chatbot-creation-service'=>'https://digital.lazyplex.com/services/ai-automation/',
 '/lazy-plex-social-media-management-services'=>'https://digital.lazyplex.com/services/social-media-marketing/',
 '/contact-3'=>'https://lazyplex.com/contact/',
 '/blog-grid'=>'https://lazyplex.com/insights/',
 '/blog-list'=>'https://lazyplex.com/insights/',
 '/inside-the-lazy-plex-ecosystem'=>'https://lazyplex.com/businesses/',
 ];
 if(isset($map[$path])) { wp_redirect($map[$path],301,'Lazy Plex Legacy URL Recovery'); exit; }
},1);
