<?php

declare(strict_types=1);

use Livewire\Livewire;
use Relaticle\Flowforge\Tests\Fixtures\Modern\TestBoard;
use Relaticle\Flowforge\Tests\Fixtures\Modern\TestRememberPositionBoard;

test('a board does not remember its position by default', function () {
    $component = Livewire::test(TestBoard::class);
    $board = $component->instance()->getBoard();

    expect($board->remembersPosition())->toBeFalse()
        ->and($board->getViewData()['config']['rememberPosition'])->toBeFalse();

    $component->assertDontSeeHtml('data-remember-position');
});

test('a board that remembers its position carries the name of its livewire component', function (?string $groupBy) {
    $component = Livewire::withQueryParams(array_filter(['groupBy' => $groupBy]))->test(TestRememberPositionBoard::class);
    $board = $component->instance()->getBoard();

    expect($board->remembersPosition())->toBeTrue()
        ->and($board->getViewData()['config']['rememberPosition'])->toBeTrue();

    $component->assertSeeHtml('data-remember-position="' . $component->instance()->getName() . '"');
})->with([
    'flat' => [null],
    'lanes' => ['priority'],
]);

test('rememberPosition turns off again with a false condition', function () {
    Livewire::test(TestRememberPositionBoard::class, ['rememberPosition' => false])
        ->assertDontSeeHtml('data-remember-position');
});
