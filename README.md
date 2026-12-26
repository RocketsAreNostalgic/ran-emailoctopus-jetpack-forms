# RAN EmailOctopus for Jetpack Forms

**Overview** · Rockets Are Nostalgic

---

RAN EmailOctopus for Jetpack Forms lets people join your EmailOctopus list from the Jetpack forms you already have. Put a box to tick on your form, and anyone who ticks it is added to your list when they press Send.

For example, suppose a small theater has a form for group bookings, with a box that says "Send me news about shows and tickets". A teacher fills it in and ticks the box. The theater gets the inquiry, and the teacher joins its newsletter list. The next person leaves the box empty. The theater gets that inquiry too, and nothing goes to EmailOctopus.

Jetpack still runs the form, sends your notifications and saves the responses. If EmailOctopus can't be reached, you still get the message.

## What you need

- WordPress 6.8 or newer.
- PHP 8.0 or newer.
- Jetpack, with its forms turned on.
- An EmailOctopus account with at least one list. You don't need to make a form in EmailOctopus.
- The official EmailOctopus plugin, with your API key in it. This plugin uses the same key. If EmailOctopus labels your key "legacy", as it does for keys made before October 2024, create a new one. The new key works with both plugins.

## Install

1. Install and activate Jetpack, and turn on its forms.
2. Install the official EmailOctopus plugin and add your API key.
3. Download `ran-emailoctopus-jetpack-forms-<version>.zip` from [Releases](https://github.com/RocketsAreNostalgic/ran-emailoctopus-jetpack-forms/releases). Don't use GitHub's **Source code** archives.
4. In WordPress, open **Plugins → Add Plugin → Upload Plugin**, upload the ZIP, and activate **RAN EmailOctopus for Jetpack Forms**.

The plugin doesn't update itself. To update, upload the ZIP from a newer release the same way, and let WordPress replace the installed version. Your settings are kept.

## Set up a form

1. In **Jetpack → Forms**, choose or make a form with an email field and a checkbox. Publish it, and add it to a page.
2. Make a page to thank people after they send the form. Add a Shortcode block with `[ran_emailoctopus_jetpack_forms_subscription_message]` in it, so that they can see if they've joined.
3. Open **Settings → RAN EmailOctopus for Jetpack Forms**, go to the **Settings** tab and choose **Add integration profile**. Name the profile, tick your form, choose where signups should go, and save.
4. Under **Step 2**, choose the email field, the checkbox and your thank-you page, which is called the success page there. You can also match other fields to the ones in your list, and write your own messages. Save again.
5. Choose **Back to integrations** and press **Health** to check the settings. This doesn't add anyone to your list.
6. Fill in the form yourself, with the box ticked.

Nobody is added to your list until the email field, the checkbox and the success page are all set.

To start from a ready-made form, add the **Contact Newsletter Form** pattern to a page. It's in the **RAN EmailOctopus Forms** category. Jetpack saves it as a form for you.

## Use

### Profiles

A profile holds the settings for one or more forms: where signups go, which fields are used, the success page and the messages. Forms that need different settings need separate profiles. A form you don't add to a profile works as it did before.

### The success page

Every profile uses the same shortcode, and two profiles can use the same page. The plugin works out which message to show from the form that was sent. The message appears once, for up to 10 minutes after the form is sent, and only on the success page for that form. At any other time the shortcode shows nothing.

### With RAN Turnstile for Jetpack Forms

Both plugins can work on the same form. Turnstile checks the visitor first, so a bot that it stops never reaches your list. You can keep Akismet on too. If Jetpack marks a message as spam, that person isn't added.

### Change the settings in code

Developers can change what a profile uses. Each filter receives the saved value, then the profile's ID:

| Filter                                                     | Value                                                                                                             |
| ---------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------- |
| `ran_emailoctopus_jetpack_forms_emailoctopus_list_id`      | ID of the EmailOctopus list.                                                                                      |
| `ran_emailoctopus_jetpack_forms_emailoctopus_email_source` | Key of the form's email field.                                                                                    |
| `ran_emailoctopus_jetpack_forms_newsletter_source`         | Key of the checkbox or consent field.                                                                             |
| `ran_emailoctopus_jetpack_forms_emailoctopus_field_map`    | Array of matched fields, keyed by EmailOctopus tag. Each has a `source` (the form field's key) and a `transform`. |
| `ran_emailoctopus_jetpack_forms_contact_success_url`       | Address of the success page.                                                                                      |

A field's key is its label in lowercase, with anything other than a to z and 0 to 9 replaced by underscores. "First name" becomes `first_name`. If you change the success page's address, the shortcode still only works on the page chosen in the settings.

## Limits worth knowing first

- **Only forms listed in Jetpack → Forms:** an older form that was built into a page may need making again there.
- **One profile for each form:** don't connect the same form to EmailOctopus through another plugin either, because both would act on the same signup.
- **Only a checkbox or Jetpack's consent field counts as a yes:** you can't use a dropdown or a set of choices. The consent field can count sending the form as saying yes, so only choose that for a form that does nothing but sign people up, and says so.
- **Field labels:** each field you use needs its own label, with at least one letter from a to z, or a number, in it. A label written entirely in another alphabet, such as "Новости", can't be chosen in the settings. Forms that share a profile need the same labels, on the same kinds of field.
- **Fields with a set format:** a value that doesn't fit the field in EmailOctopus is left out, and the person is still added. A number field needs a whole number, and a choice has to match one of the choices in your list exactly. A date field needs a date like 2026-12-31, so set the date field on your Jetpack form to that format.
- **People already on your list:** they aren't added again, and their details in EmailOctopus don't change. Someone who has unsubscribed may still count as being on the list.
- **Page caching:** if a visitor sees a saved copy of the page that's more than about 12 hours old, their signup may be skipped. Leave pages with these forms out of your cache, or clear it more often than that.
- **On multisite:** each site has its own profiles and its own EmailOctopus key. To activate the plugin for the whole network, activate Jetpack for the network first.
- **Deleting the plugin:** this removes its profiles, the EmailOctopus names it saved, and its notes about who signed up from your saved responses, on every site if you use a network. The responses, your EmailOctopus key and the people on your list stay.

## What's sent to EmailOctopus

- **When someone ticks the box and sends the form,** your site asks EmailOctopus for your list's settings, then sends their email address, any other fields you've matched, and your API key. If they don't tick it, nothing is sent.
- **When you add a profile, open its settings or run a health check,** your site sends your API key and asks for the names and fields of your lists. It doesn't send anything about your visitors.

You're responsible for your own EmailOctopus and Jetpack accounts, and for telling your visitors about these services. See EmailOctopus's [privacy policy](https://emailoctopus.com/legal/privacy) and the [Jetpack Privacy Center](https://jetpack.com/support/privacy/).

## Where next

- [Quality checks](https://github.com/RocketsAreNostalgic/ran-emailoctopus-jetpack-forms/blob/main/QUALITY.md): how to run the checks on your own computer.
- [Releases](https://github.com/RocketsAreNostalgic/ran-emailoctopus-jetpack-forms/blob/main/RELEASE.md): how a version is built and published.
- [Support](https://github.com/RocketsAreNostalgic/.github/blob/main/SUPPORT.md): what to include in a question or bug report, and what to leave out.
- [Contributing](https://github.com/RocketsAreNostalgic/.github/blob/main/CONTRIBUTING.md): how to report issues and suggest changes.
- [Security](https://github.com/RocketsAreNostalgic/.github/blob/main/SECURITY.md): how to report a security problem privately.

## License

Licensed under [GPL-2.0-or-later](LICENSE). The license doesn't cover the Rockets Are Nostalgic™ name and logos, which are our trademarks. This project is independent, and isn't affiliated with or endorsed by WordPress, EmailOctopus or Automattic.

The EmailOctopus and Jetpack logos are adapted from those companies' official WordPress plugins and belong to them.
