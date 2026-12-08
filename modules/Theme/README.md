# Theme and branding

Theme is Administrator-only. Signed-in Administrators can save over LAN; the loopback-only simulator remains available for development. Saves require CSRF and the current theme fingerprint. API credential restrictions are unchanged.

The Custom palette uses Accent for buttons and links, and Flare for subtle background tints. The CRM generates readable light and dark palettes from these colors. Saved legacy colors remain in effect until a brand color is changed. Selecting a preset keeps the saved custom palette available.

The Theme page has separate Browser tab icon and Top-left logo uploads, local previews, and a trash-can removal button for each custom image. Removal takes effect on Save theme and falls back to built-in branding. Reset unsaved changes restores the saved previews. No upload means keep the saved image. Selecting a replacement clears the pending removal for that slot.

Source uploads: PNG, JPEG or WebP up to 10 MiB and 40 million decoded pixels. Browser canvas proportionally reduces larger images to a maximum edge of 256 pixels for favicons or 1024 pixels for logos, without upscaling or cropping. PNG encoding preserves transparency; further proportional reductions keep the saved image within 256 KiB. Small images are retained unchanged. SVG and arbitrary file contents are rejected. JavaScript submits image data URLs with the regular form; no executable/public upload files are created. The server independently decodes and validates the final bytes (256 KiB maximum) and dimensions (1024 maximum). Images persist inside private `storage/site-theme.json`. Optional `CRM_THEME_STORE` supplies an isolated path for tests. Existing files without icon fields remain compatible.

The application sidebar renders the logo with contained proportions. The saved favicon is used in the staff workspace, sign-in and visitor inquiry views. Confirmation/errors retain the previous saved settings on failures; oversized/invalid images and stale saves do not replace them.

Checks: `php tests/theme-settings.php`, `node tests/preview-http.cjs` (including the isolated theme icon HTTP suite), `node tests/staff-auth-http.cjs`.

Both preview launch scripts configure private `storage/runtime-tmp` as PHP's system and upload temporary directory and verify it is writable before launch. Large ordinary POST bodies also spill into PHP temporary files, so this is required even for encoded icon submissions. Restart the preview after changing startup settings. The HTTP icon suite exercises two larger images to cover that buffering path.
