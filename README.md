# Remote Content Bundle

Mautic plugin that replaces a token in email HTML with content fetched from a remote URL.

## Token

Use this token in a Mautic email:

```text
{remotecontent=FULL_URL}
```

The plugin fetches the URL in the token and replaces the token with the returned HTML.

## Install

1. Copy `RemoteContentBundle` into your Mautic `plugins/` directory.
2. Clear Mautic cache.
3. Reload or install the new plugin in Mautic.
4. Open the Mautic Plugins page.
5. Find `Remote Content`.
6. Enable/publish the plugin.
7. Open the plugin page and review the available settings.

If you are updating an existing copy, replace the whole plugin folder instead of copying only changed files.

Example Mautic cache reset commands:

```bash
php /path/to/mautic/bin/console cache:clear --env=prod
php /path/to/mautic/bin/console cache:clear --env=dev
```

Typical setup flow:

1. Copy the plugin folder under `plugins/RemoteContentBundle`
2. Reset/clear Mautic cache
3. Reload plugins or run the plugin install/update flow in Mautic
4. Open the plugin in Mautic and make sure it is enabled
5. Check the plugin settings page before testing emails

## Usage

1. Open the email in Mautic.
2. Switch to code mode.
3. Paste the token where the remote content should render.
4. Save the email.
5. Send a test.

## Cache

The plugin caches fetched content by URL in two layers:

- in memory for the current PHP process
- in a persistent file cache with TTL

That means:

- if the same remote URL is used multiple times during one send/render process, it is fetched once and then reused from memory
- if multiple PHP processes or send workers use the same remote URL, they can reuse the persistent cached copy
- this helps reduce repeated HTTP requests to the remote source
- it can improve send performance and reduce load on the remote site

Important:

- the persistent cache is not permanent
- TTL controls how long the cached remote content stays valid
- after TTL expires, the plugin fetches the URL again and refreshes the cache
- if caching is disabled or TTL is `0`, the plugin falls back to per-process memory caching only

## Notes

- Use `https` URLs.
- The fetched response should be ready-to-render HTML.
- If the remote request fails, the token is replaced with an empty string.
