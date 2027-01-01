<?php

declare(strict_types=1);

namespace MaintenanceMode\Joomla;

use Joomla\CMS\Access\Access;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Event\Content\BeforeDisplayEvent;
use Joomla\CMS\Event\Module\AfterCleanModuleListEvent;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\Multilanguage;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Event\DispatcherInterface;
use Joomla\Event\Event;
use MaintenanceMode\AllowList;
use MaintenanceMode\Channel;
use MaintenanceMode\Decision;
use MaintenanceMode\Log;
use MaintenanceMode\Outcome;
use MaintenanceMode\Policy;
use MaintenanceMode\Request;
use MaintenanceMode\Settings;
use MaintenanceMode\Texts;
use MaintenanceMode\Typed;
use YOOtheme\Application;
use YOOtheme\Config;
use YOOtheme\View;

use function YOOtheme\app;

/**
 * Applies the decision on Joomla, on `onAfterRoute`. Joomla's own "Site Offline" switch stays in charge:
 * while it is on, visitors without `core.login.offline` get the chosen article rendered by the normal
 * template instead of the template's offline.php.
 */
final class Gate
{
    /** Developer event: listeners read and replace the `rules` argument (arrays, see README). */
    public const EVENT = 'onYoolabMaintenanceAllow';

    public function __construct(
        private SiteApplication $app,
        private DatabaseInterface $db,
        private DispatcherInterface $dispatcher,
    ) {}

    /** Set once this request gets the chosen article: hide the header and footer, keep it out of the page cache. */
    private ?Settings $serving = null;

    /** @return Settings|null the settings when this request is served the chosen article */
    public function serving(): ?Settings
    {
        return $this->serving;
    }

    public function handle(): void
    {
        $app = $this->app;
        $active = (bool) $app->get('offline');
        $preview = $app->getInput()->getString(Request::PREVIEW, '') !== '';
        // The common case, on every request of an open site: no database query.
        if (!$active && !$preview) {
            return;
        }

        $settings = Settings::fromArray(self::themeConfig($this->db)[Settings::KEY] ?? null);
        $request = $this->request($preview);
        $bypass = (bool) $app->getIdentity()?->authorise('core.login.offline');
        $decision = Policy::decide($settings, $request, $active, $bypass, $this->articleAvailable($settings->page), $this->allowList());

        // No article chosen = the owner wants Joomla's own offline screen: nothing to warn about.
        if ($decision->why === 'page_unavailable' && $active && $settings->page > 0) {
            Log::throttled(Typed::string($app->get('tmp_path')), 3600, 'WARN', 'page_unavailable', ['article' => $settings->page]);
        }

        match ($decision->outcome) {
            Outcome::Pass => null,
            Outcome::ServePage => $this->servePage($settings, $decision),
            Outcome::Refuse => $this->refuse($decision),
        };
    }

    private function request(bool $preview): Request
    {
        $input = $this->app->getInput();
        $option = Typed::string($input->getCmd('option', ''));

        if ($option === 'com_users') {
            // The login form and its POST keep Joomla's own offline screen.
            return new Request(Channel::Login);
        }
        if ($option === 'com_ajax') {
            $params = ['option' => $option];
            // com_ajax runs one handler: the first of these that is set.
            foreach (['module', 'plugin', 'template'] as $handler) {
                // As getCmd() filters it; that one promises a string, and a list in the address still comes back as a list.
                $name = $input->get($handler, '', 'cmd');
                if (!empty($name)) {
                    $params[$handler] = is_string($name) ? $name : '';
                    if ($handler === 'plugin') {
                        $params['group'] = Typed::string($input->getCmd('group', ''));
                    }

                    return new Request(Channel::Api, $params);
                }
            }
            // YOOtheme takes the request when `p` survives the cmd filter, then routes the raw value. Next to a
            // handler above it does not count: com_ajax would run that handler all the same.
            $route = $input->getRaw('p', '');
            if (is_string($route) && !empty($input->getCmd('p', ''))) {
                $params['p'] = $route;
            }

            return new Request(Channel::Api, $params);
        }

        return new Request(Channel::Page, array_filter(['option' => $option]), $this->isHome(), $preview);
    }

    /**
     * Joomla marks the home menu item active for every address without a menu item of its own, so the
     * request must also match that item's query (option, view, id...).
     */
    private function isHome(): bool
    {
        $active = $this->app->getMenu()->getActive();
        if ($active === null || !$active->home) {
            return false;
        }
        $input = $this->app->getInput();
        foreach ($active->query as $key => $value) {
            if ($key !== 'Itemid' && is_scalar($value) && Typed::string($input->getString((string) $key, '')) !== (string) $value) {
                return false;
            }
        }

        return true;
    }

    private function servePage(Settings $settings, Decision $decision): void
    {
        $article = $settings->page;
        $this->serving = $settings;
        $input = $this->app->getInput();
        // The article's own page numbers and print view too: a page it does not have is an error, not the article.
        foreach (['task', 'layout', 'tmpl', 'catid', 'controller', 'Itemid', 'limitstart', 'start', 'limit', 'showall', 'print'] as $key) {
            $input->set($key, null);
        }
        foreach (['option' => 'com_content', 'view' => 'article', 'id' => $article, 'format' => 'html'] as $key => $value) {
            $input->set($key, $value);
        }

        // Joomla prints the heading, title and description of the menu item an address belongs to: use the home page's.
        $menu = $this->app->getMenu();
        $home = $menu->getDefault($this->language()->getTag());
        if ($home !== null) {
            $menu->setActive((int) $home->id);
        }

        // For this request only: otherwise the application would swap the template file for offline.php.
        $this->app->set('offline', false);
        $this->app->allowCache(false);
        if ($decision->status !== 200) {
            $this->app->setHeader('Status', (string) $decision->status, true);
        }
        $this->headers($decision);
    }

    private function refuse(Decision $decision): void
    {
        $this->app->allowCache(false);
        $this->app->setHeader('Status', (string) $decision->status, true);
        $this->app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $this->headers($decision);
        $this->app->sendHeaders();
        $message = (new Texts($this->app->getLanguage()?->getTag() ?? ''))->get('The site is closed for now.');
        echo json_encode(['code' => 'yoolab_maintenance', 'message' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->app->close();
    }

    private function headers(Decision $decision): void
    {
        foreach ($decision->headers as $name => $value) {
            $this->app->setHeader($name, $value, true);
        }
        if ($decision->noindex) {
            $this->app->setHeader('X-Robots-Tag', 'noindex', true);
        }
    }

    /**
     * `onAfterInitialiseDocument`, after YOOtheme has built the theme config there (it does after routing). Header (with
     * toolbar and mobile header, rendered inside it) and footer off for this request: the header template
     * has no config switch, so a View loader filtered to that one template renders it empty; the footer
     * renders only when `~theme.footer.content` is set.
     */
    public function hideChrome(): void
    {
        if ($this->serving === null || $this->serving->showChrome || !class_exists(Application::class, false)) {
            return;
        }
        app(View::class)->addLoader(static fn(): string => '', '~theme/templates/header');
        app(Config::class)->set('~theme.footer.content', null);
    }

    /** `onContentBeforeDisplay`, before Joomla's own plugin adds them: links to the previous and next hidden article. */
    public function hideNavigation(BeforeDisplayEvent $event): void
    {
        if ($this->serving !== null) {
            $event->getParams()->set('show_item_navigation', 0);
        }
    }

    /**
     * `onAfterCleanModuleList`: modules around the article (latest articles, for example) would show titles and links of
     * the closed site.
     */
    public function hideModules(AfterCleanModuleListEvent $event): void
    {
        if ($this->serving === null || $this->serving->showChrome) {
            return;
        }
        $event->updateModules(array_values(array_filter(
            $event->getModules(),
            static fn(object $module): bool => !in_array($module->position ?? '', Settings::CHROME_POSITIONS, true),
        )));
    }

    /** For the administrator: the chosen article exists but visitors cannot get it. */
    public static function adminWarning(DatabaseInterface $db, CMSApplication $app): ?string
    {
        if (!$app->get('offline')) {
            return null;
        }
        $page = Settings::fromArray(self::themeConfig($db)[Settings::KEY] ?? null)->page;
        if ($page < 1) {
            return null;
        }
        // User 0 = someone who is not signed in.
        $article = self::article($db, $page, Access::getAuthorisedViewLevels(0));
        $language = Typed::string($article['language'] ?? null);
        $texts = new Texts($app->getLanguage()?->getTag() ?? '');

        return match (true) {
            $article === null => $texts->get('Yoolab Maintenance Mode: visitors cannot open the chosen article, so they get Joomla\'s plain offline screen. It is missing, unpublished, outside its publishing dates or not public, or its category is. Choose another article in the YOOtheme customizer, Settings → Maintenance Mode, or change this one.'),
            $language !== '*' && Multilanguage::isEnabled($app, $db) => $texts->get('Yoolab Maintenance Mode: the chosen article is in one language (%s), so visitors of the other languages get Joomla\'s plain offline screen. Set the article\'s language to "All" to show it to everyone.', $language),
            default => null,
        };
    }

    /** Otherwise com_content would answer with an error, and Joomla's own offline screen is the better page. */
    private function articleAvailable(int $id): bool
    {
        $article = $id > 0 ? self::article($this->db, $id, $this->app->getIdentity()?->getAuthorisedViewLevels() ?? [1]) : null;

        return $article !== null
            && (!Multilanguage::isEnabled($this->app, $this->db) || in_array($article['language'] ?? null, ['*', $this->language()->getTag()], true));
    }

    /** The language of this request. Joomla promises "or none", which holds only before the application has started. */
    private function language(): Language
    {
        return $this->app->getLanguage() ?? throw new \UnexpectedValueException('Joomla has no language');
    }

    /**
     * The article when these access levels may read it now, by the rules of com_content's own ArticleModel: published, within
     * its dates, in a published category, and both readable.
     *
     * @param array<mixed> $levels
     * @return array<string, mixed>|null
     */
    private static function article(DatabaseInterface $db, int $id, array $levels): ?array
    {
        $query = Db::query($db)
            ->select($db->quoteName(['a.state', 'a.access', 'a.language', 'a.publish_up', 'a.publish_down', 'c.published', 'c.access'], [null, null, null, null, null, 'category_state', 'category_access']))
            ->from(Db::name($db, '#__content', 'a'))
            ->join('INNER', Db::name($db, '#__categories', 'c'), Db::name($db, 'c.id') . ' = ' . Db::name($db, 'a.catid'))
            ->where(Db::name($db, 'a.id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);
        $row = Typed::map($db->setQuery($query)->loadAssoc());
        // Joomla stores dates in UTC, in a form that sorts as text.
        $now = gmdate('Y-m-d H:i:s');
        $levels = array_map(Typed::int(...), $levels);

        return Typed::int($row['state'] ?? null) === 1
            && Typed::int($row['category_state'] ?? null) > 0
            && Typed::string($row['publish_up'] ?? null) <= $now
            && Typed::string($row['publish_down'] ?? $now) >= $now
            && in_array(Typed::int($row['access'] ?? null), $levels, true)
            && in_array(Typed::int($row['category_access'] ?? null), $levels, true)
            ? $row : null;
    }

    private function allowList(): AllowList
    {
        $event = new Event(self::EVENT, ['rules' => AllowList::joomla()->toArray()]);
        $this->dispatcher->dispatch(self::EVENT, $event);
        [$list, $dropped] = AllowList::fromArray($event->getArgument('rules'));
        if ($dropped > 0) {
            Log::throttled(Typed::string($this->app->get('tmp_path')), 3600, 'WARN', 'allow_rules_dropped', ['count' => $dropped]);
        }

        return $list;
    }

    /**
     * YOOtheme's config of the default site style. Read from the database: YOOtheme loads the theme
     * config only after routing, when the template is known. Prefers the style marked default for all
     * languages, then a language default, then the oldest YOOtheme style.
     *
     * @return array<string, mixed>
     */
    public static function themeConfig(DatabaseInterface $db): array
    {
        $template = 'yootheme';
        $client = 0;
        $query = Db::query($db)
            ->select(Db::name($db, 'params'))
            ->from(Db::name($db, '#__template_styles'))
            ->where(Db::name($db, 'template') . ' = :template')
            ->where(Db::name($db, 'client_id') . ' = :client')
            ->bind(':template', $template)
            ->bind(':client', $client, ParameterType::INTEGER)
            ->order('CASE WHEN ' . Db::name($db, 'home') . " = '1' THEN 0 WHEN " . Db::name($db, 'home') . " <> '0' THEN 1 ELSE 2 END, " . Db::name($db, 'id'));
        $params = json_decode(Typed::string($db->setQuery($query, 0, 1)->loadResult()), true);
        $config = is_array($params) && is_string($params['config'] ?? null) ? json_decode($params['config'], true) : null;

        return Typed::map($config);
    }
}
