=== Google Reviews Feed by MJ Studios ===
Contributors: mjstudios
Tags: google reviews, reviews, testimonials, elementor, carousel
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.3.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show your Google reviews in a clean carousel, grid or list, updated automatically every day, week or month. Works with any theme and with Elementor.

== Description ==

Google Reviews Feed by MJ Studios displays your business's Google reviews on your website and keeps them up to date on its own.

* **Automatic updates.** Pick daily, weekly or monthly and a time; new reviews are added on that schedule. A "Fetch reviews now" button is there too.
* **Star filter.** Show only 5-star reviews, 4 stars and up, 3, 2, 1 and up, or all reviews. Optionally hide star-only reviews with no text, and hide any single review.
* **Carousel, grid or list.** A rating summary on top, floating review cards below with "Read more", arrows, dots and swipe on mobile.
* **Matches your website.** The widget reads your theme's heading, body and button fonts where it's placed, and uses your Elementor primary colour when available. No font settings needed.
* **Shortcode and Elementor widget.** Use `[mj_google_reviews]` anywhere, or the "Google Reviews" widget in Elementor.
* **Accurate preview.** The settings page previews the widget on your real front end, with your theme's styles.
* **Lightweight and private by default.** No external libraries. CSS and JavaScript load only on pages that show reviews. API keys are never printed in page source.

= Review sources =

Choose one under Google Reviews > Connection:

* **SerpApi (recommended):** reads your public Google reviews newest first, with paging. The first fetch loads your full history; after that usually one request per update is enough. Requires a SerpApi account and API key.
* **Google Places API (New):** Google's official API. Google returns at most 5 reviews, chosen by relevance, and its terms limit caching, so these reviews are removed 30 days after Google stops returning them. Requires a Google Cloud API key with billing enabled.

This plugin is not affiliated with or endorsed by Google.

= Shortcode =

`[mj_google_reviews]`

Options: `layout="carousel|grid|list"`, `min_rating="5|4|3|2|1|0"` (0 = all), `limit="12"`, `summary="yes|no"`, `reviews="id,id"` (show only these), `first="id"` (show this review first).

== External services ==

This plugin connects to third-party services to fetch your reviews. Nothing is sent until you enter an API key and connect a business.

**SerpApi** (when "SerpApi" is the selected review source)
* What is sent: your SerpApi API key, the Google Place ID of your business (or the business name and map position you entered, when looking it up), and your site's language code.
* When: when you connect a business, when you click "Fetch reviews now", and daily, weekly or monthly at the time you choose.
* Terms and privacy: https://serpapi.com/legal

**Google Places API (New)** (when "Google Places API" is the selected review source)
* What is sent: your Google API key, the Place ID or the text you entered to find your business, and your site's language code.
* When: when you connect a business, when you click "Fetch reviews now", and daily, weekly or monthly at the time you choose.
* Terms: https://cloud.google.com/maps-platform/terms  Privacy: https://policies.google.com/privacy

**GitHub**
* What is sent: a request for one public file with the newest version number. Nothing about your website or visitors.
* When: when WordPress checks for updates.
* Terms and privacy: https://docs.github.com/site-policy

**Google (in your visitors' browsers)**
* Reviewer profile photos are loaded from Google's image servers (googleusercontent.com), and the "Write a review" and review count links open Google Maps.
* Privacy: https://policies.google.com/privacy

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or install it from Plugins > Add New.
2. Activate it, then open **Google Reviews** in the admin menu.
3. Under Connection, choose a review source, paste your API key and your Google Maps link (or Place ID), and save.
4. Click **Fetch reviews now**.
5. Add the Elementor "Google Reviews" widget or the `[mj_google_reviews]` shortcode to any page.

== Frequently Asked Questions ==

= Why does the Google Places API only show 5 reviews? =

That's Google's limit for that API: at most 5 reviews per place, chosen by Google. Use the SerpApi source to show all reviews, newest first.

= How often are reviews updated? =

Daily, weekly or monthly, at the time you set. WordPress runs scheduled tasks when your site gets a visit, so the update happens at the first visit after that time.

= Will it match my theme? =

Yes. Fonts are read from your theme at the spot where the widget appears. Leave the accent colour blank to use your site's primary colour.

= What happens to my data if I delete the plugin? =

Deleting the plugin from the Plugins screen removes its settings, API keys and stored reviews.

== Screenshots ==

1. Rating summary and review cards in the carousel layout.
2. The settings screen: connection, display filters, update schedule and a live front-end preview.

== Changelog ==

= 1.3.1 =
* New: "Show this review first" in the Elementor widget, and first="id" in the shortcode. The other reviews follow, newest first.

= 1.3.0 =
* New name: Google Reviews Feed by MJ Studios. Your settings and reviews stay as they are.
* New: "Show only these reviews" in the Elementor widget, and reviews="id,id" in the shortcode, to choose the reviews each page shows. Every chosen review has a "View on Google" link.
* New: updates from MJ Studios show on the Plugins and Updates screens.

= 1.2.3 =
* Fix: long reviews now scroll inside the popup on phones, and the popup fits the visible screen.
* The popup close button stays in view while scrolling.

= 1.2.2 =
* New: choose what "Read more" does: expand inside the card, or open the full review in an accessible popup.
* Carousel arrows now have a frosted glass look.

= 1.2.1 =
* Only the API key for the selected review source is shown.
* The Elementor widget's rating summary can now follow the plugin setting (default). Existing widgets keep their choice.
* Request language now follows the site language automatically.
* The settings preview loads your site's own global fonts instead of a fixed font.
* The Trustindex import tool only appears with the Places API source, where it's useful.

= 1.2.0 =
* New: fetch frequency setting (daily, weekly or monthly).
* New: show/hide (eye) button on the API key fields. Saved keys are still never sent to the browser.
* Less frequent updates page back further so no new reviews are missed.

= 1.1.1 =
* Card, button and arrow corners now follow the theme's button style (square themes get square cards).

= 1.1.0 =
* First public release.
* Review sources: SerpApi (all reviews, newest first) or Google Places API (New).
* Carousel, grid and list layouts, star filter, shortcode and Elementor widget.
* Fonts and accent colour follow the active theme automatically.
