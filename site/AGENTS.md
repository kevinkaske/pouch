# Pouch marketing site

After each marketing site change, verify the site, commit only your own changes under `site/`, push to GitHub, and deploy the verified site using the owner's deployment instructions. Verify the live result. This checkout is shared with the app agent, so leave unrelated changes and staged files alone.

Only `site/public/` contains public site files. If deployment instructions are unavailable, complete verification and the GitHub push, then report deployment as pending.

## Production

Publish the tracked contents of `site/public/`, including `.htaccess`, to `https://www.cedarandcodehq.com/products/pouch/`. Use the DreamHost SFTP connection and macOS Keychain instructions in the sibling `cedar-and-code-marketing/AGENTS.md`. Use only the `products/pouch/` subdirectory of the web root. Preserve the parent site's routing and other products. Verify the canonical URL and assets over HTTPS after deployment.
