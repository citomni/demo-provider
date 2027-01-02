# composer.json

The `composer.json` of a provider package says what the package is and what an app must have to install it.

## Rules

- `"type": "library"`, `"license"` matching `LICENSE`, and PSR-4 autoloading of the package namespace from `src/` and of its tests from `tests/` (`autoload-dev`).
- `require` holds PHP, the extensions and the packages that the code needs in every mode, directly or through another required package. A runtime package that only one mode needs, such as citomni/http or citomni/cli, goes in `suggest`, with its minimum version in `conflict`, so an app without that mode does not have to install it.
- Constraints with a caret on the lowest release that has what the code uses, such as `^1.0.6.3`. [The lowest release](#the-lowest-release) says why, and why an app with working copies does not show that the number is too low.
- `scripts.test` runs `tests/run.php`. The branch alias of `main` names the next release line.
- No `composer.lock`: the app that installs the package locks its dependencies.
- Tests and repository metadata are `export-ignore` in `.gitattributes`, so they stay out of the installed package.

## The lowest release

Others install the package, and the packages that it requires, as releases. Only the number in the constraint, or the minimum version in `conflict`, keeps a release that is too old out of their apps. `composer require` writes only the line of releases, such as `^1.0`, as the CitOmni DevKit does in a new provider, so correct it.

An app with [working copies](https://github.com/citomni/demo-app/blob/main/composer.json.guide.md#releases-and-working-copies) of the packages does not show that the number is too low. The branch alias of a package makes its `dev-main` count as `1.0.x-dev`, which is above every release of that line. So `^1.0` and `^1.0.6.3` both accept the working copy, and a minimum version of that line in `conflict` never refuses it. The code works there too, because the working copy already has what it uses. That Composer installs the package in such an app, and that its tests pass, is therefore no proof that the number is right.

## Example

[`composer.json`](composer.json) of this package. citomni/http and citomni/cli are in `suggest` and `conflict`, because the package works in an app that has only one of them. citomni/kernel is in `require`, although citomni/infrastructure requires it as well: The code of this package uses `Moment`, and no constraint of another package promises a release that has it.
