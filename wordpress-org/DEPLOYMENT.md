# WordPress.org deployment

**RAN EmailOctopus for Jetpack Forms technical documentation** · Rockets Are Nostalgic

---

Publishing to WordPress.org is turned off. While `enabled` is `false` in [`deployment.json`](deployment.json), releases go only to GitHub, and there's no manual way around it.

When it's on, each new GitHub release is also sent to WordPress.org. The workflow first checks that the ZIP and its checksum are the ones published on GitHub. A problem on the WordPress.org side doesn't affect the GitHub release.

## Turn it on

The first submission to WordPress.org is made by hand, with the ZIP from a GitHub release. Do the rest only after WordPress.org has approved the plugin and given it a slug.

1. On GitHub, create an environment named `wordpress-org` that needs a reviewer's approval and only accepts the `main` branch. Add `WORDPRESS_ORG_USERNAME` and `WORDPRESS_ORG_PASSWORD` to it, and nowhere else.
2. In `deployment.json`, set `wordpressOrgSlug` to the approved slug and `enabled` to `true`.
3. Set `syncListingAssets` to `true` only if the artwork should be sent too.
4. Merge the change through a reviewed pull request. It applies from the next release.

## Where next

- [Releases](../RELEASE.md): how a version is built and published.
- [Directory artwork](assets/README.md): the images for the plugin's directory page.
