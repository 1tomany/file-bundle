# file-bundle

## Project overview

file-bundle is a Symfony bundle with the boilerplate code shared by our SaaS applications. It generates the files to build and deploy a project, logs exceptions and renders them as HTML pages, renders MJML emails as Twig templates, and has traits for Doctrine entities.

This is a library used by other applications. Changes to the configuration options, command names and options, entity traits, and exceptions can break them. The generated files also depend on this bundle: `ExceptionListener` extends `AbstractExceptionListener`. Applications keep their copy of these files when they upgrade, so changing a template does not fix them until they run `make:saas-project --force`.

## Commands

Use the commands below to analyze the codebase before and after making changes to it.

| Task                         | Command         |
| ---------------------------- | --------------- |
| Fix, lint, analyze, and test | `composer flat` |
| Fix code styles              | `composer fix`  |
| Run static analysis          | `composer stan` |
| Run automated tests          | `composer test` |

## Code

- Write a comment only for what the code can't say, such as a reason, a reference to a spec or a non-obvious constraint. Don't narrate the code. Docblock comments for static analysis or serialization are fine, however.
- Place each parameter on its own line, with a trailing comma, when a named method has two or more of them.
- Fix a bug by writing a test that reproduces it first.
- Keep the diff to what the task needs: no unrelated renames, reformatting or refactoring.
- Update `README.md` when the public API changes.

## Static analysis

We use PHPStan as our static analysis tool and aim for 100% compliance on the `max` setting.

## Automated tests

We use PHPUnit for our automated testing. We never aim for 100% test coverage, however, having unit tests for easily testable components is nice.

Tests mirror the structure of `src`. Each test class has two groups: `UnitTests`, followed by the name of the module being tested, like `CommandTests`.

## Changelog

Add any change that affects applications using this bundle to `CHANGELOG.md` under the version it will be released in.

## Commits

Do not commit any change to Git, that will be handled by the developer.
