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
]);

it('treats a filter that returns garbage as an empty list', function () {
    [$list, $dropped] = AllowList::fromArray('oops');

    expect($list->rules)->toBe([])->and($dropped)->toBe(0);
});

it('matches only on its own channel', function () {
    $rule = new Rule(Channel::Api, 'action', equals: 'yootheme');

    expect($rule->matches(new Request(Channel::Page, ['action' => 'yootheme'])))->toBeFalse();
});
