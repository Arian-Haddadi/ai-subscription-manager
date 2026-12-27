# Contributing

Use English and fictional examples. Start with one issue or one reproducible behavior. Keep company-specific workflows, internal endpoints and personal data out of contributions.

- Put storage and workflow rules in `src/store.php`. Enforce permissions server-side and exercise both allowed and denied paths.
- Keep only the HTTP entry point and public assets under `public/`. Escape user-provided text on output.
- Preserve currency separation, integer amounts and history. Avoid automatic provider or payment actions.
- Build the Docker image and run the HTTP tests described in the README. Include the result and relevant manual checks in your pull request.
- For UI changes check keyboard access, narrow screens and both color schemes. Use fictional accounts for screenshots.

Never commit a database, credential, export, operator log or local environment file.
