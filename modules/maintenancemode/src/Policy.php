<?php

declare(strict_types=1);

namespace MaintenanceMode;

/**
 * The single rule that decides, for every request, whether the visitor gets the real site, the chosen
 * page or an error. Pure: the CMS adapters collect the facts and apply the answer.
 */
final class Policy
{
    /**
     * @param bool $active the mode is on (WordPress: the plugin's switch; Joomla: "Site Offline")
     * @param bool $bypass the current user may see the real site
     * @param bool $pageAvailable the chosen page exists and can be shown
     */
    public static function decide(Settings $settings, Request $request, bool $active, bool $bypass, bool $pageAvailable, AllowList $allow): Decision
    {
        if ($request->preview && $bypass && $pageAvailable && $request->channel === Channel::Page) {
            return Decision::preview();
        }
        if (!$active) {
            return Decision::pass('inactive');
        }
        if ($bypass) {
            return Decision::pass('bypass');
        }
        if (in_array($request->channel, [Channel::Admin, Channel::Login, Channel::Asset], true)) {
            return Decision::pass($request->channel->value);
        }
        if ($allow->match($request) !== null) {
            return Decision::pass('allowed');
        }
        // Fail open: a deleted or unpublished page must not turn the whole site into a blank error.
        // The adapters warn the owner.
        if (!$pageAvailable) {
            return Decision::pass('page_unavailable');
        }

        return $request->channel === Channel::Api
            ? Decision::refuse($settings)
            : Decision::servePage($settings, $request->home);
    }
}
