# Security and operations

## Intended environment

This release is for local evaluation and development. The included PHP server is single-process. Do not expose it directly to the internet. No independent security audit has been performed.

For a hosted installation, use a maintained application server behind HTTPS, expose only `public/`, set `HTTPS_ONLY=1` for secure session cookies, add login throttling at the edge and protect server logs. Keep the database outside the web root. Limit shell access since operators can create managers. Account recovery, offboarding, MFA and centralized identity management require an operational plan before real use.

## Data boundaries

- Store only subscription metadata. A manager can access every entry. Use a separate database for each unrelated team.
- Passwords are hashed. Database files, session files, backups and exported CSV files still contain sensitive data. Restrict their access and use encrypted storage where required.
- Sessions expire after 30 minutes of inactivity. Sign out on a shared machine.
- State changes use server-side authorization, a session token, record versions and database transactions. History is stored in the same database and is not tamper-proof.
- Keep a consistent SQLite backup before upgrades. Test restoration in isolation. Stopping a container does not remove its named volume.
- The app records external purchases and settlements. A status change does not perform, reverse or verify a transaction with a provider.

## Reporting

Contact the maintainer privately about sensitive findings. Include a version, a concise description of the impact and a minimal example with fictional data. Do not attach real exports, session cookies, database files or passwords to public issues.
