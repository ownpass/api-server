# Contributing

Contributions are welcome, as pull requests on [GitHub](https://github.com/ownpass/api-server). For a larger change,
open an issue first, so we can agree on the approach before you spend time on it.

Found a security problem? Do not open an issue: use the [private report](https://github.com/ownpass/.github/security/advisories/new).

## Before you start

- The server must stay zero-knowledge: it never receives a key or plaintext that could open a vault. The design is in the
  [specification](https://github.com/ownpass/spec). A change to the API or the cryptography starts there.
- Keep it small on dependencies. A new package needs a good reason.
- The same queries have to work on SQLite, PostgreSQL and MySQL. Do not use SQL that only one of them understands. The
  README explains how to run the tests on each.

## A pull request

- Branch from `master`, one change per pull request, with commits that each make sense. Write commit messages in the
  imperative mood with a short subject line, such as "Add rate limit to recovery".
- Add tests. A unit test never touches a database and lives in `tests/unit`. A test that needs one is an integration
  test and lives in `tests/integration`. Write them as Arrange, Act, Assert, with one behaviour per test, and one test
  file per method, such as `tests/unit/OwnPass/Crypto/KeyDerivation/DeriveTest.php`.
- Make sure the unit tests, the integration tests on the database you can run, and PHPStan pass:
  `vendor/bin/phpunit` and `vendor/bin/phpstan analyse`. CI runs all three databases.
- A change to the schema is a new migration, not an edit of an old one, once the first release is out.
- Note what changed for users in `CHANGELOG.md`.
- Follow `.editorconfig` and the style of the code around you (PSR-12).
