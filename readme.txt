=== Popfeed ===
Contributors: popfeed
Tags: feedback, feedback button, was this helpful, user feedback, customer feedback
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add a feedback button to your site and ask "Was this page helpful?" at the end of your posts. Every response arrives in your Popfeed inbox.

== Description ==

Popfeed gives the people who use your site a quick way to tell you what works, what is broken and what they wish you had, on the page they are looking at.

This plugin connects your WordPress site to Popfeed from its settings page. There is no code to paste.

= What you get =

* **A feedback button on every page.** Visitors click it, write a few words, and send. Popfeed records the page they were on.
* **"Was this page helpful?" thumbs** at the end of your posts or pages, so readers can rate each one in one tap and add a comment if they like.
* **Blocks and shortcodes** to place the thumbs or a "Send feedback" button exactly where you want them.
* **Control over where it shows.** Hide it on pages like checkout, or show it only to signed-in users, or only to visitors who are not signed in.
* **Know who sent it.** Optionally, responses from signed-in users carry their name and email, and the form stops asking for it.
* **Changes without code.** Set the button's position, label, colors and questions in Popfeed. Your site picks up changes within an hour.

Responses arrive in your Popfeed inbox, where you can sort, tag and reply. Popfeed can also email you, post to Slack, or send each response to your own tools.

Popfeed is not analytics. It does not record sessions, make heatmaps or track visitors across sites. It counts each time the form opens, and keeps the responses visitors choose to send.

= You need a Popfeed account =

The plugin shows widgets from your Popfeed account and sends responses there. Connecting walks you through signing in or creating an account.

== Installation ==

1. In your WordPress admin, go to Plugins, then Add New Plugin, and search for Popfeed. Choose Install Now, then Activate.
2. Go to Settings, then Popfeed, and choose **Connect with Popfeed**.
3. Sign in to Popfeed, choose a feedback button and, if you want them, "Was this page helpful?" thumbs, then choose **Connect**.

You come back to WordPress, and Popfeed is live on your site.

== Frequently Asked Questions ==

= Will it slow down my site? =

No. Popfeed's script is small, loads asynchronously from cdn.popfeed.com, and never blocks your page from showing. It draws the feedback button and the "Was this page helpful?" thumbs in the visitor's browser. The form itself comes from popfeed.com only when it opens, and a response is sent only when a visitor clicks a thumb or sends the form. External services, below, lists each request the plugin and the script make, and what they send.

= Where do responses go? =

To your Popfeed inbox, at popfeed.com. Popfeed can also email you, post to Slack, or call a webhook as each response arrives.

= How do I place the thumbs myself? =

Use the "Was this page helpful?" block, or the `[popfeed]` shortcode. To stop them being added after every post, choose "Nowhere" under Settings, then Popfeed. The thumbs show once per page.

= How do I open the form from my own link or button? =

Use the Feedback button block, or the `[popfeed_button]` shortcode (set its text with `[popfeed_button label="Tell us what you think"]`). In a menu, add a custom link to `#popfeed`.

= Does it work with caching plugins? =

Yes. If you turn on "Tell Popfeed who sent feedback", check that your caching plugin does not serve cached pages to signed-in users. Most do not, by default.

= Can I change how the button looks? =

Yes, in Popfeed: open the widget and change its position, label, colors and questions. Your site picks up the change within an hour, or right away when you open Settings, then Popfeed.

= What happens when I deactivate or delete the plugin? =

Popfeed stops showing on your site right away. Deleting the plugin also removes its settings from WordPress. Your responses stay in your Popfeed account.

= Is there a filter for developers? =

`popfeed_show` decides whether a page shows Popfeed, and `popfeed_script_attributes` can change the script tag's attributes.

== Screenshots ==

1. The feedback button on the edge of the page, and "Was this page helpful?" thumbs at the end of a post.
2. Visitors rate their experience and say what could be better. Popfeed records the page they were on.
3. Settings, then Popfeed: your connected widgets, who sees them, and the pages they stay off.
4. The "Was this page helpful?" and Feedback button blocks, to place Popfeed yourself.
5. Every response arrives in your Popfeed inbox, with the page it came from.

== External services ==

This plugin connects your site to Popfeed (https://www.popfeed.com), the service that shows the feedback form and stores the responses.

* **Connecting.** When you choose Connect with Popfeed, your browser opens popfeed.com with your site's address and the address of its Popfeed settings page, so Popfeed can send you back.
* **Keeping widgets up to date.** When the site connects, every hour after, and when you open Settings, then Popfeed, your site's server asks popfeed.com for the display settings of each connected widget. The request carries the widget's ID and your site's address.
* **On every page that shows Popfeed.** Visitors' browsers load Popfeed's script from cdn.popfeed.com. The script also opens a connection to www.popfeed.com, so the form opens quickly later, but sends nothing over it as the page loads.
* **When the form opens.** This happens when a visitor clicks the button, or at a moment you set in Popfeed if you choose to have it ask on its own. The visitor's browser asks popfeed.com for the form, sending the page's address and title and the address the visitor came from. Popfeed counts the open.
* **When a visitor responds.** When a visitor clicks a thumb or sends the form, their browser sends Popfeed what they chose and wrote, the page's address and title, the address they came from, the last few pages they viewed on your site during that visit, how long they had been on the page and how far they had scrolled, the size of their browser window, their language and time zone, and, like any web request, their IP address and browser details. If you turn on "Tell Popfeed who sent feedback", a signed-in user's name, email address and WordPress user ID are sent with their response.
* **Page screenshots.** On paid Popfeed plans, unless you turn "Attach a page screenshot" off in Popfeed, the script takes a picture of what the visitor could see after they send their feedback and sends it to Popfeed. Popfeed's form is left out of the picture and form fields are blanked. The script loads the code that takes the picture from cdn.popfeed.com. For an image whose own host does not let other sites read it, the script sends the image's address to popfeed.com, which fetches it so it can appear in the picture.

Popfeed's terms of service: https://www.popfeed.com/terms-of-service/
Popfeed's privacy policy: https://www.popfeed.com/privacy-policy/

== Changelog ==

= 1.0.0 =
* First release: connect from the settings page, a feedback button, "Was this page helpful?" thumbs, blocks and shortcodes, page and audience controls, and signed-in users.
