<?php

declare(strict_types=1);

use Illuminate\Support\Js;
use Livewire\Livewire;
use Relaticle\Flowforge\Tests\Fixtures\TestBoard;
use Relaticle\Flowforge\Tests\Fixtures\TestRememberPositionBoard;

describe('remember position', function () {
    test('is off by default', function () {
        $component = Livewire::test(TestBoard::class);
        $board = $component->instance()->getBoard();

        expect($board->remembersPosition())->toBeFalse()
            ->and($board->getViewData()['config']['rememberPosition'])->toBeFalse();

        $component->assertSeeHtml('rememberPosition: null');
    });

    test('hands the script the name of its livewire component', function () {
        $component = Livewire::test(TestRememberPositionBoard::class);
        $board = $component->instance()->getBoard();

        expect($board->remembersPosition())->toBeTrue()
            ->and($board->getViewData()['config']['rememberPosition'])->toBeTrue();

        $component->assertSeeHtml('rememberPosition: ' . Js::from($component->instance()->getName()));
    });

    test('turns off again with a false condition', function () {
        Livewire::test(TestRememberPositionBoard::class, ['rememberPosition' => false])
            ->assertSeeHtml('rememberPosition: null');
    });

    test('names the scrollers the script records', function () {
        $html = Livewire::test(TestRememberPositionBoard::class)->html();

        expect(substr_count($html, 'flowforge-columns '))->toBe(1)
            ->and(substr_count($html, 'flowforge-column-content '))->toBe(4);
    });
});
