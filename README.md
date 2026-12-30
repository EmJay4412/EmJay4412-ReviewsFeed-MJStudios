<div align="center">

# Google Reviews Feed by MJ Studios

**Show your Google reviews on your WordPress website, always up to date.**

![Version](https://img.shields.io/badge/version-1.3.1-9FE870?labelColor=163300)
![WordPress 6.2+](https://img.shields.io/badge/WordPress-6.2%2B-21759B)
![PHP 7.4+](https://img.shields.io/badge/PHP-7.4%2B-777BB4)
![Works with Elementor](https://img.shields.io/badge/Elementor-widget%20included-92003B)
[![License: GPL v2 or later](https://img.shields.io/badge/license-GPL--2.0--or--later-blue)](LICENSE)

<a href="https://github.com/EmJay4412/EmJay4412-ReviewsFeed-MJStudios/raw/main/releases/mjs-reviews-feed-for-google-1.3.1.zip"><img src=".github/download-button.svg" width="460" alt="Download the plugin"></a>

Version 1.3.1, ready to install in WordPress

<img src=".github/images/carousel.png" alt="Carousel of Google reviews with the overall rating and a Write a review button">

</div>

## Why this plugin

People check your Google reviews before they contact you. Those reviews sit on Google, though, not on the page where a visitor decides. Copying them over by hand goes out of date and looks made up.

This plugin fetches your real Google reviews, saves them on your website and adds new ones on a schedule. Visitors see your rating, the review text and a link to Google, where they can check that it's genuine.

It's a good fit for local businesses, clinics, law firms, restaurants, trades and agencies: anyone with a Google Business Profile.

## What it does

| | |
| --- | --- |
| **Updates itself** | Fetches new reviews daily, weekly or monthly, at the time you choose. |
| **Three layouts** | Carousel, grid or list, all with touch and phone support. |
| **You choose what shows** | Filter by stars, hide single reviews, pick the exact reviews for each page, and choose which one comes first. |
| **Links to the source** | Your rating links to Google, and picked reviews get a "View on Google" link. |
| **Matches your website** | Uses your theme's fonts, button style and Elementor colours. |
| **Collects new reviews** | An optional "Write a review" button opens your Google review form. |
| **Light and private** | No external libraries. Styles and scripts load only on pages with reviews. API keys never appear on the page. |

## Screenshots

### Choose your layout

| Grid | List |
| --- | --- |
| <img src=".github/images/grid.png" alt="Reviews in a three-column grid"> | <img src=".github/images/list.png" alt="Reviews in a list"> |

### Pick the reviews for each page

In Elementor, choose reviews by name under **Show only these reviews**. A page about one service can then show only the reviews that mention it.

<img src=".github/images/elementor.png" alt="Elementor editor with three reviews picked for the page">

### Read the full review in a popup

Cards stay the same height, and long reviews open in a popup. You can also let them expand inside the card.

<img src=".github/images/popup.png" alt="A full review in a popup">

### On a phone

<img src=".github/images/phone.png" width="300" alt="Reviews on a phone, with swipe">

### One settings page

Connect your business, choose what shows and set the update schedule.

<img src=".github/images/settings.png" alt="Settings page with the connection, rating and next update">

See every stored review, and hide any you don't want on your website.

<img src=".github/images/manage.png" alt="List of stored reviews, each with a Hide button">

<sub>The business and the reviews in these screenshots are made up.</sub>

## Install

1. [Download the zip](https://github.com/EmJay4412/EmJay4412-ReviewsFeed-MJStudios/raw/main/releases/mjs-reviews-feed-for-google-1.3.1.zip). Don't unzip it.
2. In WordPress, go to **Plugins > Add New Plugin > Upload Plugin**, choose the zip and click **Install Now**, then **Activate**.
3. Open **Google Reviews** in the menu. Choose a review source, paste your API key and your Google Maps link, and save.
4. Click **Fetch reviews now**.
5. Add the reviews to a page, with the widget or the shortcode below.

New versions show up on your dashboard like any other plugin update.

## Choose a review source

The plugin needs an API key from one of these services:

| | SerpApi (recommended) | Google Places API |
| --- | --- | --- |
| Reviews | All of them, newest first | At most 5, chosen by Google |
| You need | A SerpApi account | A Google Cloud account with billing on |
| Good to know | Usually one request per update after the first fetch | Reviews are removed 30 days after Google stops returning them, as its terms require |

Both services have their own prices and limits, so check those before you start.

## Add reviews to a page

**Elementor:** search the widget panel for "Google Reviews" and drag it in.

**Anywhere else:** use the shortcode.

```text
[mj_google_reviews]
[mj_google_reviews layout="grid" min_rating="4" limit="6"]
```

| Option | Values |
| --- | --- |
| `layout` | `carousel`, `grid` or `list` |
| `min_rating` | `5`, `4`, `3`, `2`, `1`, or `0` for all |
| `limit` | The most reviews to show, such as `12` |
| `summary` | `yes` or `no`, for the rating block on top |
| `reviews` | Review ids separated by commas, to show only those |
| `first` | The id of the review to show first |

## Questions

<details>
<summary><b>Do I need Elementor?</b></summary>

No. The shortcode works with any theme and editor. The Elementor widget is there if you use Elementor.
</details>

<details>
<summary><b>Why do I only see 5 reviews?</b></summary>

That's the limit of the Google Places API. Switch to SerpApi to show all of them.
</details>

<details>
<summary><b>What data does it send?</b></summary>

Your API key, your business's Place ID and your site's language go to the review source you chose, only when you connect a business or fetch reviews. WordPress also reads one public file from this repository to check for a new version. Reviewer photos load from Google's servers. The full list is in the plugin's [readme](mjs-reviews-feed-for-google/readme.txt).
</details>

<details>
<summary><b>Why is the plugin folder called mjs-reviews-feed-for-google?</b></summary>

That was its first name. WordPress recognises an installed plugin by its folder, so renaming it would switch the plugin off on websites that already use it.
</details>

## For developers

| Path | What's there |
| --- | --- |
| `mjs-reviews-feed-for-google/` | The plugin |
| `releases/` | The installable zip, and `update.json`, which websites read for updates |
| `bin/release.py` | Builds a release |

To release a new version:

1. Raise the version in `mjs-reviews-feed-for-google.php` (two places) and `readme.txt`, and add the changes to `readme.txt` and `CHANGELOG.md`.
2. Run `python3 bin/release.py`. It builds the zip and `update.json`, and updates the version and download links on this page.
3. Commit and push `main`. Websites see the update within about 12 hours, or at once with **Check again**.

See the [changelog](CHANGELOG.md) for what changed in each version.

## About

Made and maintained by [MJ Studios](https://mjstudios.tech/). Found a bug or have an idea? [Open an issue](https://github.com/EmJay4412/EmJay4412-ReviewsFeed-MJStudios/issues).

Licensed under the [GPL, version 2 or later](LICENSE). Not affiliated with or endorsed by Google.
