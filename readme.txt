=== RAN EmailOctopus for Jetpack Forms ===
Contributors: rocketsarenostalgic
Tags: emailoctopus, jetpack forms, newsletter, contact form, signup form
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
X-Release-Please-Start-Version: x-release-please-start-version
Stable tag: 2.3.4
X-Release-Please-End: x-release-please-end
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html

Let people join your EmailOctopus list from the Jetpack forms you already have. Only those who tick the box are added.

== Description ==

Someone who fills in your contact form is already interested in what you do. That's a good moment to ask if they'd like your newsletter, but Jetpack doesn't connect to EmailOctopus by itself.

RAN EmailOctopus for Jetpack Forms adds that step. Put a box to tick on your Jetpack form, and anyone who ticks it is added to your EmailOctopus list when they press Send. Everyone else's message reaches you as usual, and their address stays out of your list. It suits a venue, charity, shop or small business that already uses both, and would rather have one form than two.

= An example =

Suppose you run a small theater. Your group bookings form asks for a name, an email address and which show people want to see. You add a box that says "Send me news about shows and tickets".

A teacher fills it in and ticks the box. You get their inquiry, and they join your newsletter list with their first and last names filled in. The next person leaves the box empty. You get their inquiry, and nothing goes to EmailOctopus.

= Different forms, different lists =

You choose which forms take signups. Your school visits form can add people to a list for teachers, while your newsletter page adds them to your main list. Any form you don't choose carries on as before.

For each one, you can:

* send signups to any of your EmailOctopus lists.
* match the form's fields to the ones in your list, and split a full name into first and last.
* choose the page people see after they press Send.
* write your own messages for people who have joined, need to confirm by email, or were already on the list.

If several forms need the same settings, they can share them.

= What stays the same =

Jetpack still runs the form, sends your notifications and saves the responses. If EmailOctopus can't be reached, you still get the message, and your thank-you page can tell the visitor that the signup didn't work.

If Jetpack marks a message as spam, that person isn't added to your list.

= How it differs from EmailOctopus's own plugin =

EmailOctopus's plugin puts forms you've made in EmailOctopus on your site. Use that if a signup form is all you need.

This plugin is for when the form is a Jetpack one, because you're also asking for something else. You need both plugins, because this one uses the EmailOctopus account you've connected in theirs.

= What you need =

You need Jetpack with its forms turned on, an EmailOctopus account, and the official EmailOctopus plugin with your API key in it.

If EmailOctopus labels your API key "legacy", as it does for keys made before October 2024, create a new one there and save it in the EmailOctopus plugin. The new key works with both plugins. You don't need to make a form in EmailOctopus.

Your form also has to be listed in **Jetpack → Forms**. Jetpack now puts new forms there for you, but an older form that was built into a page may need making again.

== Installation ==

1. Install and activate Jetpack, and turn on its forms.
2. Install the official EmailOctopus plugin and add your API key.
3. In **Plugins → Add Plugin**, search for "RAN EmailOctopus for Jetpack Forms", then install and activate it.
4. In **Jetpack → Forms**, choose or make a form with an email field and a checkbox. Publish it, and add it to a page.
5. Make a page to thank people after they send the form. Add a Shortcode block with `[ran_emailoctopus_jetpack_forms_subscription_message]` in it, so that they can see if they've joined.
6. Open **Settings → RAN EmailOctopus for Jetpack Forms**, go to the plugin's own **Settings** tab and choose **Add integration profile**. Name it, tick your form, choose where signups should go, and save.
7. Under **Step 2**, choose the email field, the checkbox and your thank-you page (called the success page there), then save again. Nobody is added to your list until all three are set.
8. Choose **Back to integrations** and press **Health** to check the settings, then fill in the form yourself with the box ticked.

== Frequently Asked Questions ==

= Do people have to tick a box? =

Yes, on most forms. If they leave it empty, nothing about them goes to EmailOctopus.

Jetpack also has a consent field that can count sending the form as saying yes. Only choose that for a form that does nothing but sign people up, and says so.

= Can I ask people to confirm by email? =

Yes. Turn on double opt-in for the list in EmailOctopus. EmailOctopus then sends the confirmation email, and your thank-you page asks people to look for it.

= What if someone is already on my list? =

They aren't added again, and their details in EmailOctopus don't change. Your thank-you page tells them they've already signed up.

That means anyone who types in another person's address can find out that it's on your list. If that worries you, rewrite the message for people who are already on the list so that it matches the one for new signups.

Someone who has unsubscribed may still count as being on the list, so ticking the box may not bring them back.

= Why isn't my form in the settings? =

It has to be listed in **Jetpack → Forms**, and published. If you built it into a page with an older version of Jetpack, make it again there and swap it in.

= Why aren't people being added? =

Press **Health** next to the profile. It checks your form, your thank-you page, your field choices and your connection to EmailOctopus, and doesn't add anyone to your list. A common cause is a missing thank-you page.

= Does it add everyone who has already filled in my form? =

No. It only works on messages sent after you've set it up.

= Does it work with RAN Turnstile for Jetpack Forms? =

Yes. Turnstile checks the visitor first, so a bot that it stops never reaches your list.

= Does it work on multisite? =

Yes. Each site has its own settings and its own EmailOctopus key. To activate the plugin for the whole network, activate Jetpack for the network first.

= What happens if I delete the plugin? =

Your forms go back to being ordinary Jetpack forms. The plugin removes its settings, and its notes about who signed up from your saved responses, on every site if you use a network. Your responses, your EmailOctopus key and the people on your list all stay.

== External services ==

This plugin sends newsletter signups to EmailOctopus.

* **When someone ticks the box and sends the form,** your site asks EmailOctopus for your list's settings, then sends their email address, any other fields you've matched, and your API key. If they don't tick it, nothing is sent.
* **When you add a profile, open its settings or run a health check,** your site sends EmailOctopus your API key and asks for the names and fields of your lists. It doesn't send anything about your visitors.

You may need to mention this in your privacy policy. See EmailOctopus's [terms](https://emailoctopus.com/legal/terms) and [privacy policy](https://emailoctopus.com/legal/privacy).

Jetpack handles the form itself under its own terms. See the [Jetpack Privacy Center](https://jetpack.com/support/privacy/) and [Automattic's Terms of Service](https://wordpress.com/tos/).

This plugin is made by [Rockets Are Nostalgic](https://rocketsarenostalgic.com/). It isn't affiliated with EmailOctopus, Automattic or Jetpack. We also make [other WordPress plugins](https://wordpress.org/plugins/author/rocketsarenostalgic/).

The EmailOctopus and Jetpack logos are adapted from those companies' official WordPress plugins and belong to them.

== Screenshots ==

1. A newsletter signup form, with a box to tick.
2. Two forms, each sending signups to its own place in EmailOctopus.
3. The settings for one of them, matching the form's fields to EmailOctopus.

== Changelog ==

= 2.4.0 =
* The plugin now uses version 2 of EmailOctopus's API. If EmailOctopus labels your API key "legacy", create a new one there and save it in the EmailOctopus plugin. Until you do, nobody new is added to your list.
* You can choose any list in your account, without making an EmailOctopus form for it first. If a profile uses an EmailOctopus form, choose a list for it before you update, or your profiles won't load.
* If a value doesn't fit its EmailOctopus field, such as a word in a number field, it's left out and the person is still added.
* If someone ticks several choices in a field you've matched, all of them are sent, not only the first.
* A ticked signup box now works on sites that aren't in English. Before, people who ticked it there may not have been added.
* Fields are no longer missed because their label has a comma or other punctuation in it.
* If the label of a field you chose contains &, < or >, check that the field is still chosen in the settings after you update. If it isn't, that form won't add anyone to your list until you choose it again.
* The list of profiles shows the names of your forms and lists, and an EmailOctopus list without a name appears as "Untitled".
* Deleting the plugin now removes its settings, and its notes about who signed up, on every site if you use a network.
* The settings page has a new header.
* Tested with WordPress 7.2.

See the [full history on GitHub](https://github.com/RocketsAreNostalgic/ran-emailoctopus-jetpack-forms/blob/main/CHANGELOG.md).

== Upgrade Notice ==

= 2.4.0 =
This version needs an EmailOctopus API key that isn't labeled "legacy". If a profile uses an EmailOctopus form, choose a list for it before you update, or your profiles won't load. If a field's label contains &, < or >, check that the field is still chosen afterwards.
