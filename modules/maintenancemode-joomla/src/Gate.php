<?php

declare(strict_types=1);

namespace MaintenanceMode\Joomla;

use Joomla\CMS\Application\SiteApplication;
use Joomla\Database\DatabaseInterface;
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

    public function handle(): void
    {
        $app = $this->app;
        if (!$app->get('offline')) {
            return;
        }

        $settings = Settings::fromArray(self::themeConfig($this->db)[Settings::KEY] ?? null);
        $request = $this->request();
        $bypass = (bool) $app->getIdentity()?->authorise('core.login.offline');
        $decision = Policy::decide($settings, $request, true, $bypass, $this->articleAvailable($settings->page), $this->allowList());

        // No article chosen = the owner wants Joomla's own offline screen: nothing to warn about.
        if ($decision->why === 'page_unavailable' && $settings->page > 0) {
            Log::throttled((string) $app->get('tmp_path'), 3600, 'WARN', 'page_unavailable', ['article' => $settings->page]);
        }

        match ($decision->outcome) {
            Outcome::Pass => null,
            Outcome::ServePage => $this->servePage($settings->page, $decision),
            Outcome::Refuse => $this->refuse($decision),
        };
    }

    private function request(): Request
    {
        $input = $this->app->getInput();
        $option = (string) $input->getCmd('option', '');

        if ($option === 'com_users') {
            // The login form and its POST keep Joomla's own offline screen.
            return new Request(Channel::Login);
        }
        if ($option === 'com_ajax') {
            $params = array_filter([
                'option' => $option,
                'p' => (string) $input->getString('p', ''),
                'plugin' => (string) $input->getCmd('plugin', ''),
                'module' => (string) $input->getCmd('module', ''),
                'group' => (string) $input->getCmd('group', ''),
            ], static fn(string $value): bool => $value !== '');

            return new Request(Channel::Api, $params);
        }

        return new Request(Channel::Page, array_filter(['option' => $option]), $this->isHome());
    }

    /**
     * Joomla marks the home menu item active for every address without a menu item of its own, so the
     * request must also match that item's query (option, view, id...).
     */
    private function isHome(): bool
    {
        $active = $this->app->getMenu()?->getActive();
        if ($active === null || !$active->home) {
            return false;
        }
        $input = $this->app->getInput();
        foreach ($active->query as $key => $value) {
            if ($key !== 'Itemid' && is_scalar($value) && (string) $input->getString((string) $key, '') !== (string) $value) {
                return false;
            }
        }

        return true;
    }

    private function servePage(int $article, Decision $decision): void
    {
        $input = $this->app->getInput();
        foreach (['task', 'layout', 'tmpl', 'catid', 'controller', 'Itemid'] as $key) {
            $input->set($key, null);
        }
        foreach (['option' => 'com_content', 'view' => 'article', 'id' => $article, 'format' => 'html'] as $key => $value) {
            $input->set($key, $value);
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
        echo '{"code":"yoolab_maintenance","message":"The site is closed for now."}';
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

    /** Published and visible to the current visitor's access levels: otherwise com_content shows an error. */
    private function articleAvailable(int $id): bool
    {
        if ($id < 1) {
            return false;
        }

        $query = $this->db->getQuery(true)
            ->select($this->db->quoteName(['state', 'access']))
            ->from($this->db->quoteName('#__content'))
            ->where($this->db->quoteName('id') . ' = :id')
            ->bind(':id', $id, \Joomla\Database\ParameterType::INTEGER);
        $row = $this->db->setQuery($query)->loadAssoc();
        if (!is_array($row) || (int) $row['state'] !== 1) {
            return false;
        }

        $levels = $this->app->getIdentity()?->getAuthorisedViewLevels() ?? [1];

        return in_array((int) $row['access'], array_map('intval', $levels), true);
    }

    private function allowList(): AllowList
    {
        $event = new Event(self::EVENT, ['rules' => AllowList::joomla()->toArray()]);
        $this->dispatcher->dispatch(self::EVENT, $event);
        [$list, $dropped] = AllowList::fromArray($event->getArgument('rules'));
        if ($dropped > 0) {
            Log::throttled((string) $this->app->get('tmp_path'), 3600, 'WARN', 'allow_rules_dropped', ['count' => $dropped]);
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
        $query = $db->getQuery(true)
            ->select($db->quoteName('params'))
            ->from($db->quoteName('#__template_styles'))
            ->where($db->quoteName('template') . ' = :template')
            ->where($db->quoteName('client_id') . ' = :client')
            ->bind(':template', $template)
            ->bind(':client', $client, \Joomla\Database\ParameterType::INTEGER)
            ->order('CASE WHEN ' . $db->quoteName('home') . " = '1' THEN 0 WHEN " . $db->quoteName('home') . " <> '0' THEN 1 ELSE 2 END, " . $db->quoteName('id'));
        $params = json_decode((string) $db->setQuery($query, 0, 1)->loadResult(), true);
        $config = is_array($params) && is_string($params['config'] ?? null) ? json_decode($params['config'], true) : null;

        return is_array($config) ? $config : [];
    }
}
