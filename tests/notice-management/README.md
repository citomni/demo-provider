# Notice management suite

Checks for the ids that `\CitOmni\DemoProvider\Controller\NoticeManagementController` takes from its routes. The cases send requests over HTTP to an app with the real `App` and the real Registries. No database.

```
php tests/notice-management/run.php
```

Expected: `1 passed, 0 failed`

The suite loads citomni/http, citomni/infrastructure and citomni/kernel from the directory in `CITOMNI_TEST_VENDOR`, as [`tests/README.md`](../README.md#other-packages) describes. Without one of them, it prints one `SKIP` line and ends with `0 passed, 0 failed, 1 skipped`. Without citomni/testing there, it fails.

## How it works

[`TestApp`](https://github.com/citomni/testing#testapp) makes an app of citomni/infrastructure and this package, turns the management pages on in its cfg and serves it with PHP's built-in web server. The app has no database, and no request gets that far: `expire()` checks the id and then the CSRF token, and a post without a token goes back to the page. A 303 therefore shows that the id has passed its check.

With `(int)$id` in place of `PositiveInt::parse($id)`, the check fails: `07` gets the 303 of notice 7.

## Checks

| Check | Covers |
|---|---|
| A post to end a notice answers 404 when its id is no positive int, before it checks the CSRF token | `expire()` with 0, a leading zero and two numbers above `PHP_INT_MAX`; 7 and `PHP_INT_MAX` pass; nothing is logged as an error |

What ending a notice changes is covered by the [notices suite](../notices/README.md). The other actions are not covered.

`php tests/run.php` runs every suite of the package.
