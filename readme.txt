=== Qowwa Forms for HubSpot ===

Contributors: qowwa
Tags: hubspot, forms, crm, contact form, lead generation
Requires at least: 5.8
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 1.0.7
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Embed and customize HubSpot CRM forms on WordPress with full styling control. Works with HubSpot free tier.

== Description ==

Qowwa Forms for HubSpot allows you to embed and fully customize HubSpot CRM forms on your WordPress site with complete styling control. Perfect for users on HubSpot's free tier who want to customize form appearance beyond the limitations of embedded iframes.

= Key Features =

* Full Styling Control - Customize colors, fonts, and layout
* Hybrid Connection Mode - Choose between Direct to Contacts or Existing Forms
* Gutenberg Block - Easy drag-and-drop form builder
* Elementor Widget - Add forms via Elementor page builder
* No Coding Required - Visual form builder with live preview
* Spam Protection - Built-in honeypot field
* Responsive Design - Mobile-friendly forms out of the box
* Custom Field Mapping - Map WordPress fields to HubSpot properties

== Installation ==

= Method 1: Manual Installation =

1. Download the plugin files
2. Upload the `qowwa-forms-for-hubspot` folder to `/wp-content/plugins/`
3. Activate the plugin through the 'Plugins' menu in WordPress
4. Go to Settings → Qowwa Forms to configure

= Method 2: From WordPress.org =

1. Go to Plugins → Add New
2. Search for "Qowwa Forms for HubSpot"
3. Click "Install Now" and then "Activate"

== Setup Guide ==

= Option 1: Direct to Contacts (Recommended) =

This mode creates contacts directly in HubSpot without needing to create forms in HubSpot first.

1. Go to Settings → Qowwa Forms
2. Select "Direct to Contacts" mode
3. Get your HubSpot Access Token (see plugin settings for steps)
4. Paste the token into the "Private App Access Token" field
5. Click "Test Connection" to verify
6. Save Changes

= Option 2: Use Existing HubSpot Forms =

This mode submits to existing HubSpot forms and triggers form-specific workflows. Enter your Portal ID and Form GUID in the plugin settings.

== Frequently Asked Questions ==

= Does this work with HubSpot's free tier? =

Yes! This plugin was specifically designed to work with HubSpot's free tier.

= Can I use multiple forms on one page? =

Yes, each form block or widget is independent and can have different settings.

= Does this support custom HubSpot properties? =

Yes, in "Direct to Contacts" mode, use the exact property name from HubSpot in the field name.

= What shortcode should I use? =

Use `[hscf_form]`. Optional attributes include `form_id`, `button_text`, colors, and a `fields` string—see the plugin source or support docs for the full attribute list.

= I use Elementor and my widget disappeared after updating. What happened? =

Version 1.0.5 renames the Elementor widget ID to meet WordPress.org prefix rules. Re-add the "Qowwa HubSpot Form" widget from the Elementor panel and configure it again, or restore the widget from a revision if needed.

== External services ==

This plugin is not affiliated with or endorsed by HubSpot, Inc. "HubSpot" is a trademark of HubSpot, Inc.

This plugin connects to HubSpot's APIs (hosted at `api.hubapi.com`) to send form submissions and, when you use the settings "Test Connection" feature, to verify your HubSpot credentials.

* **What the service is:** HubSpot provides customer relationship management (CRM), marketing, and related services. This plugin uses HubSpot's APIs so visitors can submit your WordPress forms into your HubSpot account (either as CRM contacts or as submissions to a HubSpot form, depending on the mode you choose).

* **What data is sent and when:** When a visitor submits a form on your site, the field values they entered (for example name, email, phone, and any other mapped fields) are transmitted to HubSpot. If you use "Direct to Contacts" mode, the plugin may also send your HubSpot Private App access token with those API requests (stored in your WordPress database as a site option). If you use "Existing HubSpot Forms" mode, your Portal ID and form identifiers are used to route submissions. When you click "Test Connection" in the plugin settings, the plugin sends a request to HubSpot using the credentials you entered to confirm they work.

* **Terms and privacy:** HubSpot's services are provided by HubSpot, Inc. Please review HubSpot's terms of service and privacy policy: https://legal.hubspot.com/terms-of-service and https://legal.hubspot.com/privacy-policy

== Changelog ==

= 1.0.6 =
* Removed legacy `[hubspot_custom_form]` shortcode; only `[hscf_form]` is registered.

= 1.0.5 =
* Prefixed shortcode: `[hscf_form]` (previously also registered a legacy tag for compatibility).
* Elementor widget internal name updated to `hscf_hubspot_form` for WordPress.org naming rules; re-insert the widget on existing Elementor layouts if needed.

= 1.0.4 =
* Renamed plugin to Qowwa Forms for HubSpot; text domain and slug `qowwa-forms-for-hubspot`.
* Documented HubSpot as an external service in this readme.
* Registered the Gutenberg block under the new name while keeping the previous block name for existing content.

= 1.0.3 =
* Version bump for release.

= 1.0.2 =
* WordPress.org plugin directory compliance (escaping, sanitization, readme)

= 1.0.0 - 2025-01-13 =
* Initial release
* Hybrid connection mode (Direct to Contacts / Existing Forms)
* Gutenberg block with visual editor
* Elementor widget support
* Full color customization
* Spam protection with honeypot
* Responsive design

== Upgrade Notice ==

= 1.0.6 =
Only `[hscf_form]` is supported. If you still used the old shortcode tag, replace it with `[hscf_form]` in your content.

= 1.0.5 =
Shortcode `[hscf_form]` is preferred; Elementor widget was renamed—re-add the widget if your layout shows a missing block.

= 1.0.4 =
Renamed for WordPress.org guidelines; readme documents external services. Existing blocks continue to work.

= 1.0.3 =
Version bump for release.

= 1.0.2 =
WordPress.org compliance updates: output escaping, input sanitization, and readme format.
