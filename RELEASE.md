# Releases

Release Please prepares each version from the commits on `main`. The shared [release workflow](https://github.com/RocketsAreNostalgic/.github/blob/main/docs/release/RELEASE_PROFILE_B.md) then publishes the exact ZIP that CI tested. Don't create tags or upload files by hand.

## Publish a version

1. Merge reviewed pull requests. After `Quality` passes on `main`, Release Please opens or updates a release pull request.
2. Work through [Before you merge a release](#before-you-merge-a-release), then merge the release pull request.
3. After `Quality` passes on `main` again, the ZIP and its checksum from that run are published on GitHub.
4. Check that the release has both files, and that its tag points to the merged commit. It can't be changed afterwards.

If a release is wrong, fix the cause and publish a new version. Never replace or rebuild an old one.

A release on GitHub doesn't update any website. To update one, upload the ZIP there.

## Before you merge a release

- [ ] `Quality` passed on the release pull request. GitHub may wait for a maintainer to approve that run, because a bot opened the pull request.
- [ ] The version and `CHANGELOG.md` are right, and `readme.txt` has an entry for the version.
- [ ] Every entry in `.github/plugin-check-exceptions.json` still applies.
- [ ] No real keys, tokens or visitor details are in the code, screenshots or translation template.
- [ ] What `README.md` and `readme.txt` say about EmailOctopus and Jetpack is still true.
- [ ] The screenshots still match the plugin, and their captions in `readme.txt`.
- [ ] `wordpress-org/deployment.json` still has `enabled` set to `false`, unless you're turning on WordPress.org publishing on purpose.

Then try the plugin on a test site with Jetpack, using an EmailOctopus list made for testing:

- [ ] With the box ticked, the person joins the list with the right details, Jetpack saves the response, and the success page shows the right message.
- [ ] With the box empty, nobody is added, and Jetpack still saves the response.
- [ ] On a site in another language, a ticked box still adds the person.
- [ ] With a wrong API key, the message is still saved, and the success page says that the signup didn't work.
- [ ] Two profiles with different lists, success pages and messages don't affect each other, or a form that isn't in a profile.
- [ ] With one profile open in two browser tabs, saving the older tab is refused, and what you typed there is kept. Saving two different profiles works.
- [ ] **Health** reports a missing success page or field, and doesn't add anyone.
- [ ] The **Contact Newsletter Form** pattern can be added to a page and works as a form.
- [ ] After you delete a profile, its forms work as ordinary Jetpack forms.

## Changelogs

Release Please writes `CHANGELOG.md` from commit titles, for developers. People who use the plugin read the changelog in `readme.txt`, and we write that by hand. Nothing checks that it's there.

Update the `readme.txt` entry in the same pull request as a change users will notice, under the next version number. If a later change raises that number, update the heading. Only the latest version is listed there, with a link to the full history.

## Version numbers

`fix:` prepares a patch release, `feat:` a minor one, and `!` or a `BREAKING CHANGE` footer a major one. `chore:` also prepares a patch release. On their own, `docs:`, `style:`, `refactor:`, `test:`, `build:` and `ci:` don't prepare one.

Release Please keeps the version the same in the plugin header, the version constant, `readme.txt`, `package.json` and the translation template. In every file but `package.json`, it finds the place to change by the `x-release-please` markers.

Keep the colons in the `readme.txt` markers. Without them, WordPress stops reading the headers there and misses the stable tag and license.

## Check the ZIP locally

```sh
pnpm release
```

This writes the ZIP to `dist/`, with only the files listed in `release-contents.txt`. It won't replace a ZIP that's already there. To check that two builds are identical, run `pnpm release:verify`.

## WordPress.org

Publishing to WordPress.org is turned off. [WordPress.org deployment](wordpress-org/DEPLOYMENT.md) explains what turns it on.
