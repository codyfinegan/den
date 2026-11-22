# Contributing to Den

## Commit messages: Conventional Commits

Every commit header is `type(scope): description` (https://www.conventionalcommits.org), and
`.githooks/commit-msg` refuses anything else. Enable it in a fresh clone with
`git config core.hooksPath .githooks`.

- Types: `feat`, `fix`, `refactor`, `perf`, `test`, `docs`, `style`, `build`, `ci`, `chore`, `revert`.
- Scope (optional, lowercase): the part of Den touched — `auth`, `http`, `database`, `config`,
  `kernel`. Leave it off when a change spans several.
- Description: imperative, lowercase start, no trailing full stop; whole header ≤ 72 characters.
- `!` before the colon marks a breaking change for apps using Den, e.g.
  `feat(auth)!: require COOKIE_NAME`. Den is a library on `0.x`: a breaking change bumps the minor
  version, anything else the patch version.

## Tooling runs in Docker

There is no PHP or Composer on the host. Run everything from this directory with the Composer
image, which has PHP 8.5 and pdo_sqlite:

    docker run --rm -u 1000:1000 -v "$PWD:/app" -w /app composer:2 <command>

for example `composer install`, `vendor/bin/pest`, `vendor/bin/phpstan analyse` or `vendor/bin/phpcs`.
