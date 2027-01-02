# Admin Controller

A Controller in the admin section, in a package that requires citomni/admin. `README.md` applies except where this file says otherwise.

## Contract

- `class XController extends \CitOmni\Admin\Controller\AdminBaseController` (citomni/admin), not `BaseController`. `init()` and `hasAdminAccess()` are overridable for the Controller's own setup and access rule, and an app that extends the Controller inherits both.
- `AdminBaseController::init()` is the admin guard: it requires `$this->app->auth->checkStrict()`, then `hasAdminAccess()`, redirects to the login path when either fails, and finally sends the admin response headers. Never bypass, duplicate or weaken it. Its source is authoritative for the current behavior.
- The package requires citomni/admin in `composer.json`, and the app lists the admin Registry in `config/providers.php`.
- The login replaces the cfg switch of `README.md`: an admin Controller needs no switch of its own.

## init() and hasAdminAccess()

- Do not declare `init()` unless the Controller needs its own setup. When it does:
  1) Initialize state that `hasAdminAccess()` depends on, such as a Policy instance.
  2) Call `parent::init()` exactly once.
  3) Initialize state that assumes an authenticated, authorized admin.
- Override `hasAdminAccess()` when the admin area needs another access rule than the default, which lets in every role at or above cfg `admin.access_role` of citomni/admin. Base it on a known Policy, Auth or Role contract. Authentication and the admin headers stay enforced by `init()`.

## Rules

- Routes in Registry `ROUTES_HTTP` under `/admin/`, with the package's own templates; see Templates below.
- A form post starts with `$this->verifyPost($action, $returnPath)` of `AdminBaseController`: it refuses to run while CSRF protection is off, verifies the token with `$action` as log context, and sends a rejected post back to `$returnPath` with an error message and a 303 redirect. An action that answers JSON makes the same refusal itself and answers a rejected token with `jsonProblem()`.
- Successful form posts: a flash message and an explicit 303 redirect (Post/Redirect/Get). JSON only for routes that are explicitly AJAX or API endpoints.
- Every admin-facing text, flash messages included, comes from `txt` with the package slug as layer and an English default. New texts go into the package's language files; see [`language/`](../../language/README.md). Another package's keys and layers are read from its language files, never assumed.
- Authorization rules belong in Policies; do not invent authentication, authorization or reauthentication rules in the Controller.

## Templates

- Admin pages of the package extend `admin/admin_layout.html@citomni/admin`, so they share the admin frame of every app. They fill its blocks `meta_title`, `page_css`, `page_content` and `page_scripts`; `admin/basic-admin-page-template.html@citomni/admin` is the starting point.
- Forms use the shared form partials of citomni/admin: `{% include "partials/form_styles.html@citomni/admin" %}` in `page_css` and `{% include "partials/form_script.html@citomni/admin" %}` in `page_scripts`, with the page content inside an element of the class `admin-form`. The header comments of the two partials document their classes and data attributes. A list page renders `admin/admin-list-clientside.html@citomni/admin` as the route's template; its comment lists the variables it reads. A column with a stored moment has the type `moment`, and its rows hold the string of the `datetime` column: The list shows it in local time and sorts by what is stored. The other types show a value as the row has it. `\CitOmni\Admin\Util\ListCell` builds its badge cells, actions and header actions, with links relative to the public root.
- `AdminBaseController` has no render helper. An action that renders an admin page pulls the flash messages once and passes them under the names that the layout displays:

```php
$flash = $this->app->flash->pullAll();

$this->app->tplEngine->render($this->routeConfig['template_file'] . '@' . $this->routeConfig['template_layer'], [
	'articles'      => $articles,
	'flash_success' => $flash['msg']['success'] ?? [],
	'flash_info'    => $flash['msg']['info'] ?? [],
	'flash_warning' => $flash['msg']['warning'] ?? [],
	'errors'        => $flash['msg']['error'] ?? [],
]);
```

- A page below a list, such as an edit page, may pass its trail as `admin_breadcrumbs`, which the layout shows above the flash messages: A list of crumbs with `label` and `path`, where `path` goes through `$url()` and `null` marks the current page. Without it, the page shows no trail.

## Pattern

Placeholder names; replace them with the real ones.

```php
<?php
declare(strict_types=1);
/*
 * License header: see src/README.md.
 */

namespace Vendor\Package\Controller;

use CitOmni\Admin\Controller\AdminBaseController;
use CitOmni\Http\Util\PositiveInt;
use Vendor\Package\Operation\PublishArticle;


/**
 * AdminArticleController: HTTP adapter for administrative article actions.
 *
 * Gives administrators the article actions of the admin section. It decides how a result is
 * answered; whether an article may be published belongs to PublishArticle.
 *
 * Rules:
 * - Start every form post with verifyPost().
 * - Change articles only through Operations.
 */
class AdminArticleController extends AdminBaseController {

	/** Path that every action redirects to; it must equal the list page's route path. */
	private const LIST_PATH = '/admin/articles.html';


	/**
	 * Publish one article and report the outcome through a flash message and a redirect.
	 *
	 * The decision belongs to PublishArticle. This action checks the request and translates the
	 * Operation's status for the browser.
	 *
	 * Behavior:
	 * - Checks CSRF before anything else, through verifyPost(); see @throws.
	 * - 404 through httpError() when the id is no positive int.
	 * - Every other path ends in a 303 redirect to LIST_PATH with exactly one flash message:
	 *     - Error when the CSRF token is rejected. Nothing is published.
	 *     - Success when the article was published.
	 *     - Warning when PublishArticle does not publish it.
	 *
	 * @param  string  $id  Article id as captured by the route.
	 * @return void
	 * @throws \RuntimeException  When CSRF protection is disabled for this request method.
	 * @see \Vendor\Package\Operation\PublishArticle::execute()  The statuses behind the flash messages.
	 * @see \CitOmni\Http\Util\PositiveInt::parse()  What counts as a positive int.
	 */
	public function publish(string $id): void {
		$this->verifyPost('admin_article_publish', self::LIST_PATH);

		$articleId = PositiveInt::parse($id);

		if ($articleId === null) {
			$this->app->errorHandler->httpError(404, ['reason' => 'article_not_found']);
		}

		$result = (new PublishArticle($this->app))->execute($articleId);

		if ($result['status'] === PublishArticle::RESULT_PUBLISHED) {
			$this->app->flash->success($this->app->txt->get('article_published', 'admin_articles', 'vendor/package', 'Article published.'));
		} else {
			$this->app->flash->warning($this->app->txt->get('article_not_published', 'admin_articles', 'vendor/package', 'The article was not published.'));
		}

		$this->app->response->redirect(self::LIST_PATH, 303);
	}


}
```
