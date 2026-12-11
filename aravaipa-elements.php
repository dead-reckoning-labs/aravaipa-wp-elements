<?php
/**
 * Plugin Name:       Aravaipa Elements
 * Plugin URI:        https://github.com/dead-reckoning-labs/aravaipa-wp-elements
 * Description:       Custom Cornerstone elements for aravaiparunning.com: race hero, distance cards, event timeline, partner grid, countdown and region map. Replaces the hand-built blocks currently rebuilt on every race page.
 * Version:           0.108.1
 * Author:            Dead Reckoning Labs
 * Author URI:        https://deadreckoninglabs.com
 * License:           GPL-2.0-or-later
 * Text Domain:       aravaipa-elements
 * Requires at least: 6.8
 * Requires PHP:      8.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ARV_ELEMENTS_VERSION', '0.108.1' );
define( 'ARV_ELEMENTS_PATH', plugin_dir_path( __FILE__ ) );
define( 'ARV_ELEMENTS_URL', plugin_dir_url( __FILE__ ) );

require_once ARV_ELEMENTS_PATH . 'includes/helpers.php';

// Front end too, unlike the updater: this one writes to <head> on the page a
// visitor (and a crawler) actually requests.
require_once ARV_ELEMENTS_PATH . 'includes/seo.php';

// After seo.php, which owns arv_seo_handled_elsewhere(): this one calls it.
require_once ARV_ELEMENTS_PATH . 'includes/page-seo.php';

// The FAQ page's search box, FAQPage schema and search-term logging.
// Loaded unconditionally because it registers a shortcode, same as the
// stores below it.
require_once ARV_ELEMENTS_PATH . 'includes/faq.php';

// The single source of truth for races. Loaded on the front end too: the
// elements read from it on every page render, not just in the admin.
require_once ARV_ELEMENTS_PATH . 'includes/race-store.php';

// Phase logic and the SportsEvent builder. Beside the store rather than
// inside an element, because includes/seo.php needs both on race pages that
// contain no element at all. See the file's own header.
require_once ARV_ELEMENTS_PATH . 'includes/race-schema.php';

// Prices, start time and geo for races sold on our own registration
// platform, layered onto the race page SportsEvent through its filter.
require_once ARV_ELEMENTS_PATH . 'includes/race-schema-racegoat.php';

// Racing Team athletes: their own post type, real URLs, Person schema.
// Loaded unconditionally, not from includes/elements/, because it registers
// a shortcode and a the_content filter that must run on every request, not
// only when Cornerstone fires cs_register_elements.
require_once ARV_ELEMENTS_PATH . 'includes/athlete-store.php';
require_once ARV_ELEMENTS_PATH . 'includes/racing-team.php';
require_once ARV_ELEMENTS_PATH . 'includes/athlete-admin.php';

// Which upcoming races an athlete is registered for, matched against
// UltraSignup and rebuilt on a daily cron rather than fetched per page
// view. Loaded unconditionally: the cron hook and the admin screen both
// need to be reachable regardless of what request brought WordPress up.
require_once ARV_ELEMENTS_PATH . 'includes/athlete-upcoming.php';
require_once ARV_ELEMENTS_PATH . 'includes/athlete-results-sync.php';
require_once ARV_ELEMENTS_PATH . 'includes/athlete-articles.php';

// Records which topic a Contact Us submission picked. Loaded on every
// request because it hooks a form submission, which arrives as a POST to
// the front end.
require_once ARV_ELEMENTS_PATH . 'includes/contact-form-log.php';

// Contact Us form 84199: Turnstile freshness and the ARV reference subject
// always; the v2 form (race picker, topic help and fields) and the auto-reply
// only behind their options. Loaded on every request for the same reason.
require_once ARV_ELEMENTS_PATH . 'includes/contact-form.php';

// Open positions, read live from BambooHR. Loaded unconditionally because
// it registers a shortcode, same as the stores above it.
require_once ARV_ELEMENTS_PATH . 'includes/careers-store.php';

// Refund / credit / stay requests for an event that changed under its runners
// (Louisville 2026 venue move). Shortcode + admin-post handler + admin list.
require_once ARV_ELEMENTS_PATH . 'includes/event-options.php';

// Site-wide CSS fixes for Cornerstone layouts (photo-only columns collapsing
// when rows stack on tablet and phone).
require_once ARV_ELEMENTS_PATH . 'includes/layout-fixes.php';

// The weekly Group Runs page. Loaded unconditionally because it registers
// a shortcode, same as the stores above it.
require_once ARV_ELEMENTS_PATH . 'includes/group-runs.php';

// Past results, read by the Aravaipa Results element. An option rather than
// a post type, since nothing in it is ever edited by hand; see the file.
require_once ARV_ELEMENTS_PATH . 'includes/results-store.php';

// What the live timing board is carrying: real start times, cutoffs and
// the per-distance ids that let a chip link to its own results.
require_once ARV_ELEMENTS_PATH . 'includes/live-store.php';

// Finisher counts and winners, keyed by the same board slug the live store
// uses, so it has to load after it: arv_stats_store_find() reads the slug
// out of a race's live URL with arv_live_store_slug().
require_once ARV_ELEMENTS_PATH . 'includes/stats-store.php';
// Staff corrections to winners, laid over the stats store at read time.
require_once ARV_ELEMENTS_PATH . 'includes/stats-overrides.php';
// Tools > Results corrections, the staff screen for the above.
require_once ARV_ELEMENTS_PATH . 'includes/stats-overrides-admin.php';

// Aravaipa's broadcasts, read live from Mountain Outpost. Loaded
// unconditionally because it registers a shortcode, same as the live page
// below.
require_once ARV_ELEMENTS_PATH . 'includes/watch-store.php';

// One video on a race page. Loaded after watch-store.php, whose
// arv_watch_youtube_id() it parses URLs with, and unconditionally because
// it registers a shortcode.
require_once ARV_ELEMENTS_PATH . 'includes/race-video.php';

// One distance's interactive course map, built from its CalTopo map.
// Loaded unconditionally because it registers a shortcode.
require_once ARV_ELEMENTS_PATH . 'includes/course-map.php';

// Aravaipa's films, read from the same system's YouTube playlists. Loaded
// unconditionally for the same reason.
require_once ARV_ELEMENTS_PATH . 'includes/films-store.php';

// Aravaipa's podcasts, read from their own RSS feeds. Loaded
// unconditionally for the same reason as Watch and Films above it.
require_once ARV_ELEMENTS_PATH . 'includes/podcasts-store.php';

// Race photo galleries, Aravaipa's own and outside photographers'.
// Loaded unconditionally for the same reason as the three stores above it.
require_once ARV_ELEMENTS_PATH . 'includes/photos-store.php';

// The Square catalogue, imported by scripts/fetch-shop.mjs. An option
// rather than a live API call so the access token never reaches the web
// server, the same shape the results, race and photo stores use.
require_once ARV_ELEMENTS_PATH . 'includes/shop-store.php';

// The film tours, gathered somewhere permanent. Loaded after the Films
// store, which it reads for each film's artwork and view count.
require_once ARV_ELEMENTS_PATH . 'includes/tours-store.php';

// Aravaipa Trail Talk: a real podcast feed for a show that predates
// podcast feeds existing on this site, built from the posts and audio
// attachments that have carried it since 2016.
require_once ARV_ELEMENTS_PATH . 'includes/trailtalk-feed.php';

// Every blog post, as the same grid Watch, Films and Photos use. /blog/ is
// WordPress's own posts page and renders through the theme, which is
// exactly why it needed one of these. Loaded unconditionally, like the
// four stores above it.
require_once ARV_ELEMENTS_PATH . 'includes/articles-store.php';

// "Subscribe on YouTube", placed inside Watch and Films rather than as a
// button anywhere on its own. Loaded before both of them since each calls
// into it directly rather than through a shortcode.
require_once ARV_ELEMENTS_PATH . 'includes/media-follow.php';

// Descriptions and structured data for /media/, /film-tours/, /articles/,
// /photos/ and /shop/, which shipped with neither. Loaded after the stores
// it reads its counts from.
require_once ARV_ELEMENTS_PATH . 'includes/media-seo.php';

// The strip of links at the top of every media page: Watch, Films,
// Podcasts, Photos, Articles. Loaded unconditionally because it registers
// a shortcode, same as the stores above it.
require_once ARV_ELEMENTS_PATH . 'includes/media-subnav.php';

// The YouTube channel block. Above the hub rather than below it, because
// the hub calls arv_youtube_render() at the end of its own output and a
// function_exists guard that is always false is not a guard, it is a
// feature that silently never ships.
require_once ARV_ELEMENTS_PATH . 'includes/youtube-store.php';

// The Media hub: cards for the above plus Photos and the blog. Loaded
// unconditionally for the same reason as the three stores above it.
require_once ARV_ELEMENTS_PATH . 'includes/media-hub.php';

// The Latest feed: broadcasts, films, podcast episodes and articles,
// merged and sorted. Loaded unconditionally because it registers a
// shortcode, same as the stores it reads from.
require_once ARV_ELEMENTS_PATH . 'includes/media-latest.php';

// [app_badges app="obsession|racegoat"]: official App Store and Google Play
// badges next to where a page mentions one of our apps. Shortcode, so loaded
// unconditionally like the others.
require_once ARV_ELEMENTS_PATH . 'includes/app-badges.php';

require_once ARV_ELEMENTS_PATH . 'includes/weather.php';

// The branded live-results page. Loaded unconditionally rather than with the
// elements, because it registers a shortcode: the eventual shape of this is
// one page per race per year, which is created programmatically, and none of
// that should depend on Cornerstone being active.
require_once ARV_ELEMENTS_PATH . 'includes/live-page.php';
// Creates those pages, and fills in a race's live board URL, when the race
// reaches race week. Daily cron plus `wp arv live-pages`.
require_once ARV_ELEMENTS_PATH . 'includes/live-autopages.php';
require_once ARV_ELEMENTS_PATH . 'includes/race-admin.php';

// Generated descriptions for race pages. Loaded unconditionally: its hooks
// are wp_head and a Jetpack filter, both of which run on the front end.
require_once ARV_ELEMENTS_PATH . 'includes/race-seo.php';

// Plugin-owned /sitemap.xml: indexable posts and pages only, real lastmod (0.107.4).
require_once ARV_ELEMENTS_PATH . 'includes/sitemap.php';

// Update-notification policy. Hooks only fire during the auto-update cron,
// which runs outside wp-admin, so this cannot sit in the is_admin() block
// below.
require_once ARV_ELEMENTS_PATH . 'includes/update-emails.php';

// Token-guarded WP Rocket purge for scripts/aravaipa-cache-reset.sh, which
// cannot clear the web-user-owned page cache over SSH.
require_once ARV_ELEMENTS_PATH . 'includes/cache-purge.php';

// Aravaipa Adventures: the adventure post type, its trip page and landing
// ([arv_adventures]), the CF7 interest form's trip list, and its push to
// ActiveCampaign. Front end and admin both: the post type has to exist on
// every request.
require_once ARV_ELEMENTS_PATH . 'includes/adventures.php';
require_once ARV_ELEMENTS_PATH . 'includes/adventures-render.php';
require_once ARV_ELEMENTS_PATH . 'includes/adventures-form.php';
require_once ARV_ELEMENTS_PATH . 'includes/adventures-activecampaign.php';
// The home page section, [aravaipa_adventures_home]: every published trip
// as a photo tile. Placed on a page by hand, never by the plugin.
require_once ARV_ELEMENTS_PATH . 'includes/adventures-home.php';

// Region hub landing pages ([arv_region_hub]): photo hero, the division's
// races as shared race tiles, map, story, video, socials. Only renders where
// a page holds the shortcode.
require_once ARV_ELEMENTS_PATH . 'includes/region-hub.php';
require_once ARV_ELEMENTS_PATH . 'includes/careers-page.php';

// 2027 Racing Team application: [arv_rt_apply] on /racing-team/apply/, a
// time-gated CF7 form with Flamingo storage and wp arv-rt-apply.
require_once ARV_ELEMENTS_PATH . 'includes/racing-team-apply.php';

// Volunteer List: every upcoming race with one Volunteer button, RaceGoat
// inline when the race's shifts are live there, else its iVolunteer event.
// [aravaipa_volunteer_list] and the volunteer-list element.
require_once ARV_ELEMENTS_PATH . 'includes/volunteer-list.php';

// Admin only: every hook in updater.php answers questions WordPress only
// asks inside wp-admin (the Plugins screen, the update cron that runs
// alongside it). Loading it on the front end would just be dead weight on
// every page view a visitor makes.
if ( is_admin() ) {
	// Worked out here, from the real file, rather than spelled out as a
	// literal inside updater.php. WordPress appends a suffix when it installs
	// a plugin whose folder name is already taken, so a second upload of this
	// zip lands in aravaipa-elements-2/ alongside the original. The live site
	// is running exactly that right now. A hardcoded
	// "aravaipa-elements/aravaipa-elements.php" does not match that copy, so
	// the copy actually running the site would never be offered an update,
	// while the stale copy next to it quietly collects them.
	define( 'ARV_ELEMENTS_SLUG', plugin_basename( __FILE__ ) );
	require_once ARV_ELEMENTS_PATH . 'includes/updater.php';

	// The editing screen for the photo gallery directory, which is admin-only
	// for the same reason: it registers a menu and answers a form, and does
	// nothing at all on a page a visitor requests.
	require_once ARV_ELEMENTS_PATH . 'includes/photos-admin.php';

	// The trip editing screen: metaboxes, JSON validation, list columns.
	require_once ARV_ELEMENTS_PATH . 'includes/adventures-admin.php';
}

/**
 * Register every element with Cornerstone.
 *
 * cs_register_elements only fires when Cornerstone is active, so this is
 * already conditional. The function_exists guard is belt and braces: this
 * plugin sits on a production site whose main job is selling race entries,
 * and a fatal here would take the whole site down, not just the builder.
 */
function arv_elements_register() {
	if ( ! function_exists( 'cs_register_element' ) ) {
		return;
	}

	$elements = array(
		'race-hero',
		'distance-cards',
		'event-timeline',
		'partner-grid',
		'countdown',
		'region-map',
		'upcoming-races',
		'season-calendar',
		'race-status',
		'race-map',
		'featured-race',
		'results',
		'live-embed',
		'watch',
		'watch-race',
		'films',
		'films-rail',
		'podcasts',
		'podcast-show',
		'photos',
		'articles',
		'film-tours',
		'shop',
		'shop-rail',
		'media-subnav',
		'media-hub',
		'media-latest',
		'race-video',
		'course-map',
		'volunteer-list',
	);

	foreach ( $elements as $element ) {
		$file = ARV_ELEMENTS_PATH . 'includes/elements/' . $element . '.php';
		if ( file_exists( $file ) ) {
			require_once $file;
		}
	}
}
add_action( 'cs_register_elements', 'arv_elements_register' );

/**
 * Front-end styles.
 *
 * Loaded on every page rather than per element: Cornerstone renders elements
 * deep inside its own template pipeline, so there is no reliable render-time
 * hook to enqueue from once the page has already started streaming. The file
 * is a few KB and WP Rocket (active on this site) will combine it.
 */
function arv_elements_assets() {
	wp_enqueue_style(
		'aravaipa-elements',
		ARV_ELEMENTS_URL . 'assets/aravaipa-elements.css',
		array(),
		ARV_ELEMENTS_VERSION
	);

	// Enqueued here rather than from countdown.php because that file is only
	// required during cs_register_elements, which is not guaranteed to run
	// before wp_enqueue_scripts. The script no-ops on pages with no countdown.
	// Filtering for the season calendar. Deferred and dependency-free: the
	// list it filters is already complete in the HTML, so nothing waits on
	// this to render, and it no-ops on pages with no calendar.
	wp_enqueue_script(
		'aravaipa-calendar',
		ARV_ELEMENTS_URL . 'assets/aravaipa-calendar.js',
		array(),
		ARV_ELEMENTS_VERSION,
		true
	);

	// Opens a region's card on the first tap instead of navigating straight
	// off the homepage. Only does anything where hover does not exist; on a
	// desktop it returns immediately and the CSS keeps handling the card.
	// Search for the Results element. Hides and shows rows that are already
	// in the page; no-ops where the element is not present.
	wp_enqueue_script(
		'aravaipa-results',
		ARV_ELEMENTS_URL . 'assets/aravaipa-results.js',
		array(),
		ARV_ELEMENTS_VERSION,
		true
	);

	wp_enqueue_script(
		'aravaipa-region-map',
		ARV_ELEMENTS_URL . 'assets/aravaipa-region-map.js',
		array(),
		ARV_ELEMENTS_VERSION,
		true
	);

	wp_enqueue_script(
		'aravaipa-countdown',
		ARV_ELEMENTS_URL . 'assets/aravaipa-countdown.js',
		array(),
		ARV_ELEMENTS_VERSION,
		true
	);

	// Collapses the theme's own footer widget to an accordion on a phone.
	// No-ops anywhere the footer is not the shape it expects, so it is safe
	// to load on every page rather than only where an element renders.
	wp_enqueue_script(
		'aravaipa-footer',
		ARV_ELEMENTS_URL . 'assets/aravaipa-footer.js',
		array(),
		ARV_ELEMENTS_VERSION,
		true
	);

	// A Watch race page's segment playlist. No-ops anywhere that markup is
	// not present, same as every other script enqueued here.
	wp_enqueue_script(
		'aravaipa-watch',
		ARV_ELEMENTS_URL . 'assets/aravaipa-watch.js',
		array(),
		ARV_ELEMENTS_VERSION,
		true
	);

	// The Films page's player. No-ops anywhere that markup is not present,
	// same as every other script enqueued here.
	wp_enqueue_script(
		'aravaipa-films',
		ARV_ELEMENTS_URL . 'assets/aravaipa-films.js',
		array(),
		ARV_ELEMENTS_VERSION,
		true
	);

	// The Photos grid's search and photographer filter. No-ops anywhere
	// that markup is not present, same as every other script here.
	wp_enqueue_script(
		'aravaipa-photos',
		ARV_ELEMENTS_URL . 'assets/aravaipa-photos.js',
		array(),
		ARV_ELEMENTS_VERSION,
		true
	);

	// The Articles archive's search, category and year filters. No-ops
	// anywhere that markup is not present, same as every other script here.
	wp_enqueue_script(
		'aravaipa-articles',
		ARV_ELEMENTS_URL . 'assets/aravaipa-articles.js',
		array(),
		ARV_ELEMENTS_VERSION,
		true
	);

	// The Shop's item detail drawer. No-ops anywhere that markup is not
	// present, same as every other script here.
	wp_enqueue_script(
		'aravaipa-shop',
		ARV_ELEMENTS_URL . 'assets/aravaipa-shop.js',
		array(),
		ARV_ELEMENTS_VERSION,
		true
	);

	// The Latest feed's type filter. No-ops anywhere that markup is not
	// present, same as every other script here.
	wp_enqueue_script(
		'aravaipa-media-latest',
		ARV_ELEMENTS_URL . 'assets/aravaipa-media-latest.js',
		array(),
		ARV_ELEMENTS_VERSION,
		true
	);

	// Lets a phone scroll past the live board, which is taller than the
	// screen and does not hand its touches back. Touch devices only; see the
	// file. No-ops everywhere the board is not present.
	wp_enqueue_script(
		'aravaipa-live',
		ARV_ELEMENTS_URL . 'assets/aravaipa-live.js',
		array(),
		ARV_ELEMENTS_VERSION,
		true
	);

	// The FAQ page's search filter. No-ops anywhere that markup is not
	// present, same as every other script here.
	wp_enqueue_script(
		'aravaipa-faq',
		ARV_ELEMENTS_URL . 'assets/aravaipa-faq.js',
		array(),
		ARV_ELEMENTS_VERSION,
		true
	);

	// The Racing Team grid's region and division filters. No-ops anywhere
	// that markup is not present, same as every other script here.
	wp_enqueue_script(
		'aravaipa-team',
		ARV_ELEMENTS_URL . 'assets/aravaipa-team.js',
		array(),
		ARV_ELEMENTS_VERSION,
		true
	);

	// Group Runs' region filter. No-ops anywhere that markup is not
	// present, same as every other script here.
	wp_enqueue_script(
		'aravaipa-group-runs',
		ARV_ELEMENTS_URL . 'assets/aravaipa-group-runs.js',
		array(),
		ARV_ELEMENTS_VERSION,
		true
	);

	// Keeps closed accordion and tab panels in the accessibility tree, so
	// screen readers and AI agents can read a race page's cutoffs, aid
	// stations and schedule without clicking each one open. No-ops on pages
	// with no accordions or tabs.
	wp_enqueue_script(
		'aravaipa-a11y',
		ARV_ELEMENTS_URL . 'assets/aravaipa-a11y.js',
		array(),
		ARV_ELEMENTS_VERSION,
		true
	);
}
add_action( 'wp_enqueue_scripts', 'arv_elements_assets' );

/**
 * Clear the cached GitHub release on activation.
 *
 * Installing a zip by hand is an "install", not an "update", so the
 * upgrader hook in includes/updater.php does not fire for it. Without this,
 * a fresh install that checks GitHub while it happens to be the newest
 * release caches "you are current" for 12 hours, and a release published an
 * hour later stays invisible for the rest of that window. Exactly that
 * happened on the first real install.
 *
 * Deliberately not calling into updater.php: that file only loads in
 * wp-admin, and this needs to run whenever activation happens.
 */
function arv_elements_on_activate() {
	delete_transient( 'arv_elements_latest_release' );
	// Also drop WordPress's own cached update check, so the Plugins screen
	// reflects reality on the next load rather than up to 12 hours later.
	delete_site_transient( 'update_plugins' );
}
register_activation_hook( __FILE__, 'arv_elements_on_activate' );

/**
 * Admin notice when Cornerstone is missing, so an accidental deactivation
 * surfaces as an explanation rather than elements silently vanishing from
 * the builder.
 */
function arv_elements_dependency_notice() {
	if ( function_exists( 'cs_register_element' ) ) {
		return;
	}
	echo '<div class="notice notice-warning"><p><strong>Aravaipa Elements:</strong> Cornerstone is not active, so the custom elements are not registered. Existing pages still render their saved content.</p></div>';
}
add_action( 'admin_notices', 'arv_elements_dependency_notice' );
