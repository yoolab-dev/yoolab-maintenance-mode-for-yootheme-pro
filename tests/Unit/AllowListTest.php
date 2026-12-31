<?php

declare(strict_types=1);

use MaintenanceMode\AllowList;
use MaintenanceMode\Channel;
use MaintenanceMode\Request;
use MaintenanceMode\Rule;

it('round-trips through the array shape developers see', function () {
    [$list, $dropped] = AllowList::fromArray(AllowList::wordpress()->toArray());

    expect($dropped)->toBe(0)->and($list)->toEqual(AllowList::wordpress());
});

it('accepts a rule a developer adds, with a prefix', function () {
    [$list] = AllowList::fromArray([...AllowList::wordpress()->toArray(), ['channel' => 'api', 'param' => 'rest_route', 'prefix' => '/my-gateway/v1/webhook']]);

    expect($list->match(new Request(Channel::Api, ['rest_route' => '/my-gateway/v1/webhook/ipn'])))->toBeInstanceOf(Rule::class)
        ->and($list->match(new Request(Channel::Api, ['rest_route' => '/wp/v2/posts'])))->toBeNull();
});

it('drops invalid entries instead of opening everything', function (mixed $entry) {
    [$list, $dropped] = AllowList::fromArray([$entry]);

    expect($dropped)->toBe(1)->and($list->rules)->toBe([]);
})->with([
    'not an array' => ['rest_route'],
    'unknown channel' => [['channel' => 'everything', 'param' => 'x']],
    'admin channel' => [['channel' => 'admin', 'param' => 'x']],
    'empty param' => [['channel' => 'api', 'param' => '']],
    'empty prefix matches all' => [['channel' => 'api', 'param' => 'rest_route', 'prefix' => '']],
    'non-string equals' => [['channel' => 'api', 'param' => 'action', 'equals' => 1]],
    'empty equals' => [['channel' => 'api', 'param' => 'action', 'equals' => '']],
    'an object with the right names' => [(object) ['channel' => 'page', 'param' => 'x']],
    'an object that reads like an array' => [new ArrayObject(['channel' => 'page', 'param' => 'x'])],
]);

it('names the requests that stay open by default, in the shape developers get', function () {
    expect(AllowList::wordpress()->toArray())->toBe([
        ['channel' => 'api', 'param' => 'action', 'equals' => 'yootheme', 'prefix' => null, 'reason' => 'YOOtheme routes (admin-ajax.php?action=yootheme)'],
        ['channel' => 'page', 'param' => 'yootheme', 'equals' => null, 'prefix' => null, 'reason' => 'YOOtheme routes on the front end (?yootheme=)'],
        ['channel' => 'page', 'param' => 'wc-api', 'equals' => null, 'prefix' => null, 'reason' => 'WooCommerce payment notifications (?wc-api=)'],
    ])->and(AllowList::joomla()->toArray())->toBe([
        ['channel' => 'api', 'param' => 'p', 'equals' => null, 'prefix' => null, 'reason' => 'YOOtheme routes (index.php?option=com_ajax&p=)'],
    ]);
});

it('keeps a rule handed over as an object, and every valid rule after an invalid entry', function () {
    $rule = new Rule(Channel::Page, 'my-webhook', prefix: 'order-');
    [$list, $dropped] = AllowList::fromArray([['channel' => 'everything'], $rule, 'junk', ['channel' => 'api', 'param' => 'p', 'reason' => 7]]);

    expect($dropped)->toBe(2)->and($list->toArray())->toBe([
        ['channel' => 'page', 'param' => 'my-webhook', 'equals' => null, 'prefix' => 'order-', 'reason' => ''],
        ['channel' => 'api', 'param' => 'p', 'equals' => null, 'prefix' => null, 'reason' => ''],
    ]);
});

it('takes a request for an inner page without the preview unless told otherwise', function () {
    $request = new Request(Channel::Page);

    expect([$request->params, $request->home, $request->preview, $request->param('p')])->toBe([[], false, false, null]);
});

it('treats a filter that returns garbage as an empty list', function () {
    [$list, $dropped] = AllowList::fromArray('oops');

    expect($list->rules)->toBe([])->and($dropped)->toBe(0);
});

it('matches only on its own channel', function () {
    $rule = new Rule(Channel::Api, 'action', equals: 'yootheme');

    expect($rule->matches(new Request(Channel::Page, ['action' => 'yootheme'])))->toBeFalse();
});
