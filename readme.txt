=== SmartBot – AI Chatbot & Customer Support (GDPR, no API key) ===
Contributors: studiomeyerio
Tags: ai chatbot, chatbot, customer support, chat, ai assistant
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI chatbot that answers from your own site content in 30 languages. Free plan, no API key, no cookies, support tickets when a person is needed.

== Description ==

**SmartBot reads your public pages and answers your visitors' questions from them, around the clock.** When a visitor needs a person, it opens a support ticket and sends you an email. Free plan, no API key, no cookies.

The setup wizard opens after activation. Enter your email address, confirm it, choose where the chatbot appears, and it is live. There is no code to paste.

= What it does =

* **Answers from your own content.** SmartBot reads up to 200 public pages of your site when your account is created. After changes, start a new read in the portal. You can add your own notes and FAQs there too.
* **Hands over to a person.** When a visitor asks for one, the conversation becomes a support ticket in your portal and you get an email. You then answer by email or phone.
* **Speaks 30 languages.** Choose one language, or let the chatbot follow the language each visitor writes in.
* **Recognizes returning visitors** and what they asked about last time.
* **Looks like your site.** Set the name, color, position and greeting.
* **Appears where you want it.** On every page, on every page except the ones you exclude, or only where you place the `[smartbot]` shortcode.

= Privacy =

* No cookies, no tracking pixels, no advertising.
* Visitors are asked for their consent before they can send the first message.
* The chatbot identifies itself as an AI.
* Email addresses and phone numbers that SmartBot recognizes in a message are shortened before the message is stored or sent to the AI model. You see them in full next to the conversation, so you can reply.
* The plugin adds a text suggestion to the WordPress privacy policy guide.
* Conversations are stored in Germany until you delete them in the portal. Answers are created through the OpenAI API, see "Third-Party Services" below.

= Free plan =

50 messages per month, no credit card. When they are used up, the chat points visitors to your support email until the next month starts. That is the address you sign up with, and you can change it in the portal. The settings page tells you when the limit is reached, the portal shows the exact count.

Do you need more messages, or would you like the bot to be set up for you? StudioMeyer does that as a service, [just ask us](https://studiomeyer.io/en/contact).

= More free plugins by StudioMeyer =

* [AI-Ready WP](https://wordpress.org/plugins/ai-ready-wp/): make your site discoverable by AI agents with agents.json, llms.txt, JSON-LD and an SEO module.
* [StudioMeyer Agent Readiness](https://wordpress.org/plugins/studiomeyer-agent-readiness/): see what AI agents really get from your site and publish the machine-readable files that are missing.
* [Agent Discovery for WooCommerce](https://wordpress.org/plugins/studiomeyer-agent-discovery-for-woocommerce/): discovery endpoints for AI shopping agents in WooCommerce stores.
* [StudioMeyer Barrierefrei-Check](https://wordpress.org/plugins/studiomeyer-barrierefrei-check/): find accessibility problems (WCAG/BFSG) and generate an accessibility statement.
* [Transparency Toolkit for the EU AI Act](https://wordpress.org/plugins/studiomeyer-ai-transparency-toolkit/): chatbot disclosure, AI content labels and a notice generator.

== Installation ==

1. In WordPress, go to **Plugins > Add New**, search for "SmartBot", then click **Install Now** and **Activate**. The setup wizard opens.
2. Enter your email address and click **Create Free Account**. Open the link in the email and confirm. The wizard then continues on its own, or when you click **I have confirmed**. If you already have an account, paste your Tenant ID instead.
3. Choose where the chatbot appears. Done, SmartBot is live.

SmartBot reads your public pages after the account is created, up to 200 of them. This can take a few minutes, and answers get better once it is done.

You can change everything later under **Settings > SmartBot**.

== Frequently Asked Questions ==

= Do I need an API key? =

No. You need a free SmartBot account, which you create in the setup wizard. The AI model is included.

= What does it cost? =

The free plan has 50 messages per month and needs no credit card. When the limit is reached, the chat shows visitors your support email until the next month starts. If you need more, or a bot that is set up for you, [ask us](https://studiomeyer.io/en/contact).

= Why do I have to confirm my email address? =

So that nobody can create an account with your address. The account and the Tenant ID only exist after you have clicked the button behind the link in the email. The link is valid for 24 hours. Please look in your spam folder if nothing arrives.

= What happens when a visitor wants to talk to a person? =

SmartBot passes the request on. You get an email and find a support ticket with the whole conversation in the portal, together with the email address or phone number if the visitor left one. There is no live chat, you answer by email or phone.

= Which languages does the chatbot speak? =

30, among them English, German, Spanish, French, Italian, Portuguese, Dutch, Polish, Swedish and Turkish. Under **Settings > SmartBot > Answer Language** you can choose one of them, or "Automatic" to follow the visitor. The consent question, the buttons and the default greeting exist in English, German and Spanish, all other languages see them in English. The admin area of the plugin is available in the same three languages. Languages written from right to left are not supported yet.

= What about GDPR and cookies? =

SmartBot sets no cookies and asks visitors for consent before the first message. It stores a random visitor ID and that consent in the browser (localStorage). Messages are processed through the OpenAI API and stored on servers in Germany. In the portal you can delete a visitor together with all conversations. Please mention the chatbot in your privacy policy, the plugin suggests a text under **Settings > Privacy**. A plugin alone cannot make a website compliant, so please check your own case.

= Can I show the chatbot on some pages only? =

Yes. Exclude pages by their ID, or set "Show on" to the shortcode option and place `[smartbot]` on the pages where the chatbot should appear.

= Can I change what it looks like and what it says? =

Yes. Name, color, position, greeting, your own FAQs and instructions for the tone are set in the SmartBot portal.

= Does it work with my theme and page builder? =

The chatbot is a floating window that does not depend on the theme or the page builder. It is loaded through the standard WordPress script queue.

== Third-Party Services ==

SmartBot is a hosted service by StudioMeyer. This plugin connects your site to it and does not work without it.

= On pages where the chatbot appears =

* **Service:** `https://smartbot.studiomeyer.io`
* **When the page loads:** the visitor's browser loads the chat script from this address. The service receives your Tenant ID and, like every web server, the visitor's IP address and the address of your site.
* **When a visitor writes a message:** the message, a random visitor ID and the language are sent to the service. The conversation is stored on servers in Germany until you delete it in the portal. Email addresses and phone numbers that the service recognizes are shortened in the conversation and kept in full only with the visitor's record. When a request is passed on to you, the service sends an email to your support address.
* **OpenAI:** the answer is created by an AI model through the OpenAI API. For this, the service sends the conversation and matching parts of your site content to OpenAI. For a returning visitor it adds the name, if the visitor gave one, the topics and a short summary of earlier conversations. The text of your public pages is stored there as a searchable knowledge base for your bot. By default, OpenAI may keep API requests for up to 30 days to detect abuse. See the [OpenAI privacy policy](https://openai.com/policies/privacy-policy/) and the [OpenAI services agreement](https://openai.com/policies/services-agreement/).

= In the admin area =

* **Creating an account:** when you click "Create Free Account", your email address, the domain, name and language of your site and the language of your user account are sent to the service. It sends you an email. The account is created after you have confirmed the address, and only then does the service read your public pages.
* **Waiting for the confirmation:** while the setup page is open, the plugin asks the service every few seconds whether you have confirmed. It sends a random code for this, not your email address.
* **Connection and plan:** when you open the SmartBot settings, the plugin asks the service whether your Tenant ID is valid (usually once per hour) and whether the monthly limit is reached (at most every ten minutes). It sends the Tenant ID and, as with every request from WordPress, the address of your site and its WordPress version.

StudioMeyer [privacy policy](https://studiomeyer.io/privacy) and [terms of service](https://studiomeyer.io/terms). You can also create an account at [smartbot.studiomeyer.io/register](https://smartbot.studiomeyer.io/register).

== Screenshots ==

1. The chatbot answers a visitor's questions from the content of the site (example bakery).
2. The same chat on a phone.
3. The setup wizard opens after activation.
4. Create the free account with your email address, or paste an existing Tenant ID.
5. Confirm your email address. The wizard then continues on its own.
6. Choose where the chatbot appears.
7. The settings page shows the connection, the free plan and the display options.
8. When a visitor asks for a person, a support ticket appears in your SmartBot portal.

== Changelog ==

= 1.1.0 =
* New: You confirm your email address before the free account is created. The setup wizard and the settings page wait for the confirmation and continue on their own.
* New: The settings page shows your plan and tells you when the monthly limit is reached.
* New in the SmartBot service: You get an email when a visitor asks for a person, and you can delete a visitor with all conversations in the portal.
* Changed: "Show on" has two clear options now. The third one did the same as "All pages". Your setting is kept.
* Changed: Saving an unknown Tenant ID shows an error and keeps the working connection.
* Fixed: The settings page called SmartBot active although the chatbot was switched off, and the setup wizard said it was live although the Tenant ID was wrong.
* Fixed: A short service interruption no longer marks a correct Tenant ID as invalid for an hour.
* Fixed: Error messages when creating an account say what went wrong.
* Fixed: Excluding a post no longer hides the chatbot on the blog page or in archives.
* Fixed: Deleting the plugin removes all of its settings, on a multisite network for every site.
* Fixed: The German and Spanish translations also work in WordPress 6.0 to 6.7.
* Security hardening.
* Tested up to WordPress 7.2.

= 1.0.12 =
* Removed: Links and notices for SmartBot Pro, which is no longer offered.
* Changed: "Learn More" on the settings page now opens the SmartBot plugin page on studiomeyer.io.

= 1.0.11 =
* New: Choose the language your chatbot answers in, per site: 30 languages, or "Automatic" to follow the language each visitor writes in. Settings → SmartBot → Answer Language.
* Fixed: The chatbot answered in German on sites whose language was neither English nor Spanish. A French, Italian or Dutch site would get German replies with no way to change it.
* Fixed: The chat window itself (buttons, input placeholder, connection errors, the opening greeting) was always German, even when the bot replied in another language.

= 1.0.10 =
* New: Full German (de_DE) translation of the plugin interface. The admin UI now speaks English, German and Spanish.

= 1.0.9 =
* New: Full Spanish (es_ES) translation of the plugin interface. The admin UI is now available in English and Spanish.

= 1.0.8 =
* New: A guided setup wizard now opens right after activation and gets your chatbot live in a few steps: create a free account, choose where the bot appears, done. No more hunting through settings.
* New: A friendly, one-time review request appears a week after setup. Dismiss it once and it never comes back.

= 1.0.7 =
* Fix: The one-click account panel now says "Free plan, no credit card needed" instead of "14-day free trial", so it matches the free plan (50 messages per month) described everywhere else. No functional changes.

= 1.0.6 =
* Compatibility: Tested up to WordPress 7.0 (released May 2026).
* Maintenance: Verified the connector, widget injection, and one-click registration against the new iframe-only block editor and the updated script loading in WordPress 7.0. No changes were required for your sites.
* Fix: The settings page no longer shows "Your SmartBot account is linked" next to a Tenant ID that failed verification. An unverified ID now gets a clear hint to double-check it in the SmartBot dashboard.
* Housekeeping: Bundled the GPL v2 license text (LICENSE.txt) with the plugin.

= 1.0.5 =
* New: One-click registration directly from WP Admin, no external signup needed
* New: Email + domain auto-detected, Tenant ID filled in automatically
* Improved: 14-day free trial starts instantly from Settings page

= 1.0.4 =
* New: Registration at smartbot.studiomeyer.io/register
* New: Direct signup link in plugin settings (no manual Tenant ID needed)
* Improved: Browser autofill support for email fields
* Improved: Updated translation template (.pot file)

= 1.0.3 =
* Enhanced privacy policy text

= 1.0.2 =
* Added Pro upgrade path and feature highlights
* Added Go Pro link to plugin action links
* Added one-time activation notice with setup guidance

= 1.0.1 =
* Added WordPress Privacy Policy integration
* Improved transient cache cleanup on settings change
* Fixed output escaping for PCP compliance
* Tested up to WordPress 6.9

= 1.0.0 =
* Initial release
* Tenant ID connection with validation
* Global, selective, and shortcode display modes
* Page exclusion support
* Admin settings page with connection status

== Upgrade Notice ==

= 1.1.0 =
Clearer connection status, plan status on the settings page, email confirmation for new accounts and security hardening. Existing connections keep working.
