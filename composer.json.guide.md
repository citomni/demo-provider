# composer.json

The `composer.json` of a provider package says what the package is and what an app must have to install it.

## Rules

- `"type": "library"`, `"license"` matching `LICENSE`, and PSR-4 autoloading of the package namespace from `src/` and of its tests from `tests/` (`autoload-dev`).
- `require` holds PHP, the extensions and the packages that the code needs in every mode, directly or through another required package. A runtime package that only one mode needs, such as citomni/http or citomni/cli, goes in `suggest`, with its minimum version in `conflict`, so an app without that mode does not have to install it.
- Constraints with a caret on the lowest release that has what the code uses.
- `scripts.test` runs `tests/run.php`. The branch alias of `main` names the next release line.
- No `composer.lock`: the app that installs the package locks its dependencies.
- Tests and repository metadata are `export-ignore` in `.gitattributes`, so they stay out of the installed package.

## Example

[`composer.json`](composer.json) of this package. citomni/http and citomni/cli are in `suggest` and `conflict`, because the package works in an app that has only one of them.
