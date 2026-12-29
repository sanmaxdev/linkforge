# Contributing to LinkForge

Thanks for your interest in improving LinkForge! Contributions of all kinds are welcome — bug fixes,
features, docs, and translations.

## Ground rules

- By contributing, you agree your work is licensed under the project's [MIT License](LICENSE).
- Be respectful — this project follows a [Code of Conduct](CODE_OF_CONDUCT.md).
- For anything non-trivial, open an issue first to discuss the approach before you start.

## Picking something to work on

1. Find an unassigned issue labelled
   [good first issue](https://github.com/sanmaxdev/linkforge/issues?q=is%3Aissue+is%3Aopen+no%3Aassignee+label%3A%22good+first+issue%22)
   or [help wanted](https://github.com/sanmaxdev/linkforge/issues?q=is%3Aissue+is%3Aopen+no%3Aassignee+label%3A%22help+wanted%22).
2. Comment `/take` on it. You are assigned automatically, so there is no need to wait for a reply.
3. Open your pull request when it is ready. A draft PR is welcome if you want early feedback.

If your plans change, comment `/drop` so someone else can pick it up. An issue with no activity for
two weeks may be given to someone else.

Have a different idea? Open an issue first, so we can agree on the approach before you spend time on it.
Small fixes such as typos can go straight to a pull request.

## Development setup

```bash
git clone https://github.com/sanmaxdev/linkforge.git
cd linkforge
composer install
npm install
cp .env.example .env
php artisan key:generate
# point DB_* in .env at a local MySQL/MariaDB database, then:
php artisan migrate --seed
npm run dev        # Vite dev server
php artisan serve
```

The test suite runs on an in-memory SQLite database, so you don't need MySQL just to run tests.

## Before you open a pull request

Run the same checks CI runs — all must pass:

```bash
vendor/bin/pint          # auto-format to the project code style
php artisan test         # full test suite
npm run build            # assets must compile
```

- **Code style:** we use [Laravel Pint](https://laravel.com/docs/pint). Run `vendor/bin/pint` before
  committing (CI runs `pint --test` and will fail on un-formatted code).
- **Tests:** add or update tests for any behavior change. Keep the suite green.
- **Commits:** keep them focused; write clear messages. Reference the issue you're addressing.
- **Scope:** one logical change per PR — it's easier to review and merge.

## Pull request process

1. Fork the repo and create a branch from `main` (e.g. `fix/redirect-loop` or `feat/qr-templates`).
2. Make your change, with tests and formatting.
3. Open a PR against `main`. Fill in the PR template.
4. CI runs automatically on every push to your PR. If your GitHub account is brand new, GitHub asks a
   maintainer to approve the first run. You can also use CI if you cannot run some checks locally: just
   say so in the PR.
5. CI (tests + lint + assets build) must pass, and a maintainer must approve before merge. `main` is
   protected — changes land only through reviewed PRs.

## Releasing (maintainers)

Releases are fully automated by [`.github/workflows/release.yml`](.github/workflows/release.yml).
To cut a release:

1. Bump the version in `config/linkforge.php` and merge it through a PR.
2. Tag the merge commit and push the tag:
   ```bash
   git tag v1.1.0
   git push origin v1.1.0
   ```
3. The `Release` workflow builds two artifacts and publishes a GitHub Release with auto-generated notes:
   - **`linkforge-v<version>.zip`** — the full, self-hostable install package (extract into your web root).
   - **`linkforge-update-v<version>.zip`** — an incremental package (only files changed since the previous
     tag) for the in-app updater under **Admin → Updates**.

## Reporting bugs / requesting features

Use the [issue templates](https://github.com/sanmaxdev/linkforge/issues/new/choose). For **security**
vulnerabilities, do **not** open a public issue — see [SECURITY.md](SECURITY.md).

Questions or ideas? Start a [Discussion](https://github.com/sanmaxdev/linkforge/discussions).
