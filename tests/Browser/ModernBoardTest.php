<?php

declare(strict_types=1);

use Pest\Browser\Api\AwaitableWebpage;
use Relaticle\Flowforge\Tests\Browser\Support\PageHandle;
use Relaticle\Flowforge\Tests\Browser\Support\Pointer;
use Relaticle\Flowforge\Tests\Fixtures\Modern\BrowserUser;
use Relaticle\Flowforge\Tests\Fixtures\Modern\Task;

use function Pest\Laravel\actingAs;

function boardPage(string $path, array $options = [], bool $dark = false): AwaitableWebpage
{
    $visit = visit($path, $options);

    return ($dark ? $visit->inDarkMode() : $visit)->assertSee('To Do');
}

function boardSeed(string $priority = 'medium'): array
{
    $rows = [['A', 'todo', 1000], ['B', 'todo', 2000], ['C', 'todo', 3000], ['D', 'in_progress', 1000]];

    return array_map(fn (array $row): Task => Task::query()->create([
        'title' => $row[0],
        'status' => $row[1],
        'order_position' => "{$row[2]}.0000000000",
        'priority' => $priority,
    ]), $rows);
}

function boardCard(Task $task): string
{
    return "[data-card-id=\"{$task->id}\"]";
}

function boardOrder(AwaitableWebpage $page, string $column): array
{
    $ids = $page->script("[...document.querySelectorAll('[data-column-id=\"{$column}\"] > [data-card-id]')].map((card) => card.dataset.cardId)");

    return array_map('intval', $ids);
}

function boardStored(string $status): array
{
    return Task::query()->where('status', $status)->orderBy('order_position')->pluck('id')->map(fn ($id): int => (int) $id)->all();
}

function boardCount(AwaitableWebpage $page, string $column): string
{
    return $page->script("document.querySelector('[data-column-root=\"{$column}\"] .ff-count').innerText.trim()");
}

function boardStyle(AwaitableWebpage $page, string $selector, string $property): string
{
    $selectorJson = json_encode($selector);
    $propertyJson = json_encode($property);

    return $page->script(<<<JS
        (async () => {
            const element = document.querySelector({$selectorJson});

            getComputedStyle(element).getPropertyValue({$propertyJson});

            await Promise.all(
                document.getAnimations()
                    .filter((animation) => animation instanceof CSSTransition)
                    .map((animation) => animation.finished.catch(() => null))
            );

            return getComputedStyle(element).getPropertyValue({$propertyJson});
        })()
    JS);
}

function boardCountRequests(AwaitableWebpage $page): void
{
    $page->script(<<<'JS'
        (() => {
            window.__updates = 0;
            const send = window.fetch;

            window.fetch = function (...args) {
                if (String(args[0]?.url ?? args[0]).includes('livewire')) {
                    window.__updates++;
                }

                return send.apply(this, args);
            };
        })()
    JS);
}

function boardUpdates(AwaitableWebpage $page): int
{
    return (int) $page->script('window.__updates');
}

function boardHoldUpdates(AwaitableWebpage $page): void
{
    $page->script(<<<'JS'
        (() => {
            const send = window.fetch;
            const held = [];
            let holding = true;

            window.fetch = function (...args) {
                if (! holding || ! String(args[0]?.url ?? args[0]).includes('livewire')) {
                    return send.apply(this, args);
                }

                return new Promise((resolve) => held.push(() => resolve(send.apply(this, args))));
            };

            window.__releaseNextUpdate = () => held.shift()();

            window.__releaseUpdates = () => {
                holding = false;
                held.splice(0).forEach((forward) => forward());
            };
        })()
    JS);
}

function boardReleaseNextUpdate(AwaitableWebpage $page): void
{
    $page->script('window.__releaseNextUpdate()');
}

function boardReleaseUpdates(AwaitableWebpage $page): void
{
    $page->script('window.__releaseUpdates()');
}

function boardPaintedCount(AwaitableWebpage $page, string $column): string
{
    $page->script('new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)))');

    return boardCount($page, $column);
}

function boardUntilCountsSettle(Pointer $pointer): void
{
    $pointer->untilScript("[...document.querySelectorAll('.ff-count > :first-child')].every((total) => getComputedStyle(total).display !== 'none')");
}

function boardWatchCounts(AwaitableWebpage $page, array $columns): void
{
    $columnsJson = json_encode($columns);

    $page->script(<<<JS
        (() => {
            window.__seenCounts = new Set();

            const sample = () => {
                window.__seenCounts.add({$columnsJson}.map((column) => document.querySelector('[data-column-root="' + column + '"] .ff-count').innerText.trim()).join('/'));
                requestAnimationFrame(sample);
            };

            requestAnimationFrame(sample);
        })()
    JS);
}

function boardSeenCounts(AwaitableWebpage $page): array
{
    $page->script('new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)))');

    return $page->script('[...window.__seenCounts]');
}

function boardTraySampler(int $budgetMilliseconds): string
{
    return <<<JS
        (() => {
            window.__trayBackgrounds = [];

            const sample = () => {
                const tray = document.querySelector('.ff-tray');

                if (tray) {
                    window.__trayBackgrounds.push(getComputedStyle(tray).backgroundColor);
                }

                if (window.__trayBackgrounds.length < 30 && performance.now() < {$budgetMilliseconds}) {
                    requestAnimationFrame(sample);
                }
            };

            requestAnimationFrame(sample);
        })()
    JS;
}

function boardFill(string $column, int $cards): void
{
    foreach (range(1, $cards) as $index) {
        Task::query()->create([
            'title' => "Card {$index}",
            'status' => $column,
            'priority' => ['low', 'medium', 'high'][$index % 3],
            'order_position' => ($index * 1000) . '.0000000000',
        ]);
    }
}

function boardScrollTo(AwaitableWebpage $page, string $selector, int $left, int $top): void
{
    $selectorJson = json_encode($selector);

    $page->script("document.querySelector({$selectorJson}).scrollTo({ left: {$left}, top: {$top}, behavior: 'instant' })");
}

function boardScrolled(AwaitableWebpage $page, string $selector): ?array
{
    $selectorJson = json_encode($selector);

    return $page->script(<<<JS
        (() => {
            const scroller = document.querySelector({$selectorJson});

            return scroller ? [Math.round(scroller.scrollLeft), Math.round(scroller.scrollTop)] : null;
        })()
    JS);
}

// The host app's Tailwind build lays out a classic board, and the test panel has none.
function boardClassicLayout(): string
{
    return <<<'JS'
        document.addEventListener('DOMContentLoaded', () => {
            const style = document.createElement('style');

            style.textContent = '.flowforge-columns { display: flex; overflow-x: auto; } .flowforge-column { flex: 0 0 300px; } .flowforge-column-content { overflow-y: auto; }';
            document.head.append(style);
        });
    JS;
}

function boardRemembered(): string
{
    return <<<'JS'
        Object.keys(sessionStorage)
            .filter((key) => key.startsWith('flowforge:position:'))
            .flatMap((key) => Object.entries(JSON.parse(sessionStorage.getItem(key))))
            .map(([scroller, { left, top }]) => `${scroller}=${left},${top}`)
            .sort()
            .join(' ')
    JS;
}

beforeEach(function () {
    actingAs(BrowserUser::query()->create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']));
});

test('a modern board page loads in a real browser', function () {
    boardSeed();

    boardPage('/modern/test-board')->assertNoJavaScriptErrors();
});

test('a card dropped between two cards keeps its place after a reload', function () {
    [$a, $b, $c, $d] = boardSeed();
    $page = boardPage('/modern/test-board');
    $pointer = Pointer::on($page);

    $pointer->drag(boardCard($d), boardCard($b), 0.25);
    $pointer->untilEquals(fn () => boardStored('todo'), [$a->id, $d->id, $b->id, $c->id], 'the stored todo order');

    expect(boardOrder($page, 'todo'))->toBe([$a->id, $d->id, $b->id, $c->id])
        ->and($d->refresh()->status)->toBe('todo');

    $page->refresh();
    $pointer->untilEquals(fn () => boardOrder($page, 'todo'), [$a->id, $d->id, $b->id, $c->id], 'the todo order after a reload');

    expect(boardOrder($page, 'in_progress'))->toBe([]);
});

test('header counts change while a card hovers and stay right after the drop', function () {
    [$a, $b, $c, $d] = boardSeed();
    $page = boardPage('/modern/test-board');
    $pointer = Pointer::on($page);

    expect(boardCount($page, 'todo'))->toBe('3')
        ->and(boardCount($page, 'in_progress'))->toBe('1');

    $pointer->press(boardCard($d))->glideTo(boardCard($b), yFraction: 0.25);

    expect(boardCount($page, 'todo'))->toBe('4')
        ->and(boardCount($page, 'in_progress'))->toBe('0')
        ->and(boardCount($page, 'completed'))->toBe('0');

    $pointer->release();
    $pointer->untilEquals(fn () => boardStored('todo'), [$a->id, $d->id, $b->id, $c->id], 'the stored todo order');
    $pointer->untilEquals(fn () => [boardCount($page, 'todo'), boardCount($page, 'in_progress')], ['4', '0'], 'the todo and in progress counts');

    expect(boardCount($page, 'completed'))->toBe('0');
});

test('header counts keep the moved values from the drop until the move settles', function () {
    [$a, $b, $c, $d] = boardSeed();
    $page = boardPage('/modern/test-board');
    $pointer = Pointer::on($page);
    boardHoldUpdates($page);

    $pointer->press(boardCard($d))->glideTo(boardCard($b), yFraction: 0.25);
    boardWatchCounts($page, ['todo', 'in_progress']);
    $pointer->release();
    $pointer->untilScript("document.querySelector('[data-pending]') !== null");

    expect(boardPaintedCount($page, 'todo'))->toBe('4')
        ->and(boardPaintedCount($page, 'in_progress'))->toBe('0');

    boardReleaseUpdates($page);
    $pointer->untilScript("! document.querySelector('[data-pending]')");

    expect(boardStored('todo'))->toBe([$a->id, $d->id, $b->id, $c->id])
        ->and(boardPaintedCount($page, 'todo'))->toBe('4')
        ->and(boardPaintedCount($page, 'in_progress'))->toBe('0')
        ->and(boardSeenCounts($page))->toBe(['4/0']);
});

test('header counts return to the original totals when a held move is refused', function () {
    [, $b, , $d] = boardSeed();
    $page = boardPage('/modern/test-board');
    $pointer = Pointer::on($page);
    boardHoldUpdates($page);

    $pointer->press(boardCard($b))->glideTo(boardCard($d), yFraction: 0.25);
    $b->delete();
    $pointer->release();
    $pointer->untilScript("document.querySelector('[data-pending]') !== null");

    expect(boardPaintedCount($page, 'todo'))->toBe('2')
        ->and(boardPaintedCount($page, 'in_progress'))->toBe('2');

    boardReleaseUpdates($page);
    $pointer->untilScript('document.body.innerText.includes("That card is no longer on the board")');
    $pointer->untilScript("! document.querySelector('[data-pending]')");

    expect(boardPaintedCount($page, 'todo'))->toBe('3')
        ->and(boardPaintedCount($page, 'in_progress'))->toBe('1');
});

test('header counts hold both moves while two drops wait for the server', function () {
    [$a, $b, , $d] = boardSeed();
    $page = boardPage('/modern/test-board');
    $pointer = Pointer::on($page);
    boardHoldUpdates($page);

    $pointer->press(boardCard($d))->glideTo(boardCard($b), yFraction: 0.25)->release();
    $pointer->untilScript('! window.Sortable.active && ! window.Sortable.dragged');
    $pointer->press(boardCard($a))->glideTo('[data-column-root="completed"]');
    boardWatchCounts($page, ['todo', 'in_progress', 'completed']);
    $pointer->release();
    $pointer->untilScript("document.querySelectorAll('[data-pending]').length === 2");

    expect(boardPaintedCount($page, 'todo'))->toBe('3')
        ->and(boardPaintedCount($page, 'in_progress'))->toBe('0')
        ->and(boardPaintedCount($page, 'completed'))->toBe('1');

    boardReleaseUpdates($page);
    $pointer->untilEquals(fn () => boardStored('completed'), [$a->id], 'the stored completed column');
    boardUntilCountsSettle($pointer);

    expect(boardPaintedCount($page, 'todo'))->toBe('3')
        ->and(boardPaintedCount($page, 'in_progress'))->toBe('0')
        ->and(boardPaintedCount($page, 'completed'))->toBe('1')
        ->and(boardSeenCounts($page))->toBe(['3/0/1']);
});

test('a refused move gives back only its own counts while another move waits', function () {
    [$a, $b, , $d] = boardSeed();
    $page = boardPage('/modern/test-board');
    $pointer = Pointer::on($page);
    boardHoldUpdates($page);

    $pointer->press(boardCard($b))->glideTo(boardCard($d), yFraction: 0.25);
    $b->delete();
    $pointer->release();
    $pointer->untilScript('! window.Sortable.active && ! window.Sortable.dragged');
    $pointer->press(boardCard($a))->glideTo('[data-column-root="completed"]')->release();
    $pointer->untilScript("document.querySelectorAll('[data-pending]').length === 2");

    expect(boardPaintedCount($page, 'todo'))->toBe('1')
        ->and(boardPaintedCount($page, 'in_progress'))->toBe('2')
        ->and(boardPaintedCount($page, 'completed'))->toBe('1');

    boardReleaseNextUpdate($page);
    $pointer->untilScript("document.querySelectorAll('[data-pending]').length === 1");

    expect(boardPaintedCount($page, 'todo'))->toBe('2')
        ->and(boardPaintedCount($page, 'in_progress'))->toBe('1')
        ->and(boardPaintedCount($page, 'completed'))->toBe('1');

    boardReleaseUpdates($page);
    $pointer->untilEquals(fn () => boardStored('completed'), [$a->id], 'the stored completed column');
    boardUntilCountsSettle($pointer);

    expect(boardPaintedCount($page, 'todo'))->toBe('1')
        ->and(boardPaintedCount($page, 'in_progress'))->toBe('1')
        ->and(boardPaintedCount($page, 'completed'))->toBe('1');
});

test('a refused drop returns the card to its index with a message', function () {
    [$a, $b, $c, $d] = boardSeed();
    $page = boardPage('/modern/test-board');
    $pointer = Pointer::on($page);

    $pointer->press(boardCard($b))->glideTo(boardCard($d), yFraction: 0.25);

    expect(boardOrder($page, 'todo'))->toBe([$a->id, $c->id]);

    $b->delete();
    $pointer->release();

    $pointer->untilScript('document.body.innerText.includes("That card is no longer on the board")');
    $pointer->untilScript("! document.querySelector('[data-pending]')");

    expect(boardOrder($page, 'todo'))->toBe([$a->id, $b->id, $c->id])
        ->and(boardOrder($page, 'in_progress'))->toBe([$d->id]);
});

test('a full column refuses a drop at hover', function () {
    [$a, $b, $c, $d] = boardSeed();
    $page = boardPage('/modern/test-browser-board');
    $pointer = Pointer::on($page);
    boardCountRequests($page);
    $requestsBefore = boardUpdates($page);

    $pointer->press(boardCard($d))->glideTo(boardCard($b), yFraction: 0.25);

    $page->assertScript("document.querySelector('[data-column-root=\"todo\"]').dataset.drop === 'blocked'")
        ->assertScript("getComputedStyle(document.querySelector('.ff-limit-hint')).display !== 'none'");

    $pointer->release();
    $pointer->untilScript('! document.documentElement.classList.contains("ff-dragging") && ! document.querySelector("[data-dragging]")');

    expect(boardUpdates($page))->toBe($requestsBefore)
        ->and(boardOrder($page, 'todo'))->toBe([$a->id, $b->id, $c->id])
        ->and(boardOrder($page, 'in_progress'))->toBe([$d->id])
        ->and($d->refresh()->status)->toBe('in_progress');

    $pointer->untilScript('! window.Sortable.active && ! window.Sortable.dragged');
    $pointer->press(boardCard($a))->glideTo(boardCard($d), yFraction: 0.25);
    $pointer->untilScript('document.querySelector(\'[data-column-root="in_progress"]\').dataset.drop === "active"');
    $pointer->release();
    $pointer->untilEquals(fn () => $a->refresh()->status, 'in_progress', 'the stored status of card A');
    $pointer->untilScript('! document.querySelector("[data-pending]")');

    expect(boardUpdates($page))->toBe($requestsBefore + 1);
});

test('the group by menu switches the board to lanes and back', function () {
    boardSeed('high');
    $page = boardPage('/modern/test-grouped-board');
    $pointer = Pointer::on($page);
    $trigger = '[id^="flowforge-group-by-"]';

    $pointer->click($trigger)->click('.ff-grouping-option:nth-child(2)');
    $pointer->untilScript('document.querySelector(\'[data-lane-id="high"]\') !== null');

    expect($page->script("document.querySelector('{$trigger}').innerText.trim()"))->toBe('Priority')
        ->and($page->script("document.querySelector('{$trigger}').hasAttribute('data-grouped')"))->toBeTrue();

    $pointer->click($trigger)->click('.ff-grouping-option:nth-child(1)');
    $pointer->untilScript('document.querySelector("[data-lane-id]") === null && document.querySelector(".ff-columns") !== null');

    expect($page->script("document.querySelector('{$trigger}').innerText.trim()"))->toBe(__('flowforge::flowforge.group_by'));
});

test('a lane label stays in view while the lanes scroll sideways and collapses its lane', function () {
    boardSeed('high');
    $page = boardPage('/modern/test-grouped-board?groupBy=priority')->resize(640, 800);
    $pointer = Pointer::on($page);
    $header = '.ff-lane-header';
    $headerLeft = "Math.round(document.querySelector('{$header}').getBoundingClientRect().left)";

    $page->script("document.querySelector('.ff-board').style.setProperty('--ff-column-width', '900px')");
    $restingLeft = $page->script($headerLeft);
    $page->script("(() => { const lanes = document.querySelector('.ff-lanes'); lanes.scrollLeft = lanes.scrollWidth; })()");
    $pointer->untilScript("(() => { const lanes = document.querySelector('.ff-lanes'); return lanes.scrollLeft > 0 && lanes.scrollLeft + lanes.clientWidth >= lanes.scrollWidth - 1; })()");

    expect($page->script($headerLeft))->toBe($restingLeft);

    $pointer->click($header);
    $pointer->untilScript("document.querySelector('{$header}').hasAttribute('data-collapsed') && [...document.querySelectorAll('[data-lane-id=\"high\"]')].every((cell) => cell.closest('.ff-cell').offsetParent === null)");

    expect($page->script("document.querySelector('{$header} .ff-lane-toggle').getAttribute('aria-expanded')"))->toBe('false');

    $page->script('(async () => { await window.Livewire.all()[0].$wire.$refresh(); })()');

    expect($page->script("document.querySelector('{$header}').hasAttribute('data-collapsed')"))->toBeTrue();

    $page->script("document.querySelector('{$header} .ff-lane-toggle').focus()");
    $page->keys("{$header} .ff-lane-toggle", 'Enter');
    $pointer->untilScript("! document.querySelector('{$header}').hasAttribute('data-collapsed')");
});

test('a card moves to another lane', function () {
    $rows = [['Low one', 'low', 1000], ['Low two', 'low', 2000], ['High one', 'high', 3000]];
    [$lowOne, $lowTwo, $highOne] = array_map(fn (array $row): Task => Task::query()->create([
        'title' => $row[0],
        'status' => 'todo',
        'priority' => $row[1],
        'order_position' => "{$row[2]}.0000000000",
    ]), $rows);

    $page = boardPage('/modern/test-grouped-board?groupBy=priority');
    $pointer = Pointer::on($page);

    $pointer->drag(boardCard($lowOne), boardCard($highOne), 0.25);
    $pointer->untilEquals(fn () => $lowOne->refresh()->priority, 'high', 'the stored priority of the moved card');

    expect($lowTwo->refresh()->priority)->toBe('low')
        ->and($page->script("[...document.querySelectorAll('[data-lane-id=\"high\"][data-column-id=\"todo\"] > [data-card-id]')].map((card) => Number(card.dataset.cardId))"))
        ->toBe([$lowOne->id, $highOne->id]);
});

test('a drag selects no text', function () {
    [, $b, , $d] = boardSeed();
    $page = boardPage('/modern/test-board');
    $pointer = Pointer::on($page);

    $pointer->press(boardCard($d))->glideTo(boardCard($b))->glideTo('[data-column-root="completed"]');

    $page->assertScript('document.documentElement.classList.contains("ff-dragging")')
        ->assertScript('window.getSelection().toString() === ""');

    $pointer->release();
    $pointer->untilScript('! document.documentElement.classList.contains("ff-dragging")');

    $page->assertScript('window.getSelection().toString() === ""');
});

test('reduced motion leaves the dragged card untilted', function () {
    [, $b, , $d] = boardSeed();
    $dragged = '.ff-card[data-dragging] > .ff-card-body';

    $page = boardPage('/modern/test-board');
    $pointer = Pointer::on($page);
    $pointer->press(boardCard($d))->glideTo(boardCard($b));
    $tilted = boardStyle($page, $dragged, 'rotate');
    $pointer->release();

    $reduced = boardPage('/modern/test-board', ['reducedMotion' => 'reduce']);
    $reducedPointer = Pointer::on($reduced);
    $reducedPointer->press(boardCard($d))->glideTo(boardCard($b));
    $untilted = boardStyle($reduced, $dragged, 'rotate');
    $reducedPointer->release();

    expect($tilted)->not->toBe('none')
        ->and($untilted)->toBe('none');
});

test('dark mode switches the defaults', function () {
    boardSeed();

    $light = boardPage('/modern/test-board');
    $dark = boardPage('/modern/test-board', dark: true);

    $dark->assertScript('document.documentElement.classList.contains("dark")');

    expect(boardStyle($dark, '.ff-tray', 'background-color'))->not->toBe(boardStyle($light, '.ff-tray', 'background-color'))
        ->and(boardStyle($dark, '.ff-card', 'background-color'))->not->toBe(boardStyle($light, '.ff-card', 'background-color'));
});

test('dragging sets the documented states', function () {
    [$a, $b, $c, $d] = boardSeed();
    $page = boardPage('/modern/test-board');
    $pointer = Pointer::on($page);

    $page->script(<<<'JS'
        (() => {
            window.__pendingSeen = false;

            new MutationObserver(() => {
                window.__pendingSeen ||= document.querySelector('[data-pending]') !== null;
            }).observe(document.body, { attributes: true, subtree: true, attributeFilter: ['data-pending'] });
        })()
    JS);

    $pointer->press(boardCard($d))->glideTo(boardCard($b), yFraction: 0.25);

    $page->assertScript('document.querySelectorAll("body > .ff-card[data-dragging]").length === 1')
        ->assertScript('document.querySelectorAll("[data-column-id=\"todo\"] > [data-placeholder]").length === 1')
        ->assertScript('document.querySelector("[data-column-root=\"todo\"]").dataset.drop === "active"');

    $pointer->release();
    $pointer->untilEquals(fn () => boardStored('todo'), [$a->id, $d->id, $b->id, $c->id], 'the stored todo order');
    $pointer->untilScript('window.__pendingSeen && ! document.querySelector("[data-pending]")');

    $page->assertScript('document.querySelectorAll("[data-dragging], [data-placeholder], [data-drop], [data-pending]").length === 0');
});

test('app tokens win at every scope', function () {
    [, $b, , $d] = boardSeed();
    $page = boardPage('/modern/test-board');
    $pointer = Pointer::on($page);

    $page->script(<<<'JS'
        (() => {
            const style = document.createElement('style');
            style.textContent = ':root { --ff-tray-bg: rgb(1, 2, 3); --ff-card-bg: rgb(7, 8, 9); } .ff-board { --ff-card-bg: rgb(4, 5, 6); }';
            document.head.append(style);
            document.querySelector('.ff-card').style.setProperty('--ff-card-radius', '3px');
        })()
    JS);

    expect(boardStyle($page, '.ff-tray', 'background-color'))->toBe('rgb(1, 2, 3)')
        ->and(boardStyle($page, boardCard($b), 'background-color'))->toBe('rgb(4, 5, 6)')
        ->and(boardStyle($page, '.ff-card', 'border-top-left-radius'))->toBe('3px')
        ->and(boardStyle($page, boardCard($b), 'border-top-left-radius'))->not->toBe('3px');

    $pointer->press(boardCard($d))->glideTo(boardCard($b), yFraction: 0.25);

    expect(boardStyle($page, 'body > .ff-card[data-dragging] > .ff-card-body', 'background-color'))->toBe('rgb(4, 5, 6)');

    $pointer->release();
});

test('app tokens win at every scope including columns and cells', function () {
    [, , , $d] = boardSeed();
    $page = boardPage('/modern/test-board');
    $pointer = Pointer::on($page);

    $page->script(<<<'JS'
        (() => {
            const todo = document.querySelector('[data-column-root="todo"]');

            todo.style.setProperty('--ff-tray-bg', 'rgb(1, 2, 3)');
            todo.style.setProperty('--ff-accent-tint', 'rgb(9, 8, 7)');
            document.querySelector('[data-column-root="in_progress"] .ff-tray').style.setProperty('--ff-tray-radius', '5px');
        })()
    JS);

    expect(boardStyle($page, '[data-column-root="todo"] .ff-tray', 'background-color'))->toBe('rgb(1, 2, 3)')
        ->and(boardStyle($page, '[data-column-root="in_progress"] .ff-tray', 'background-color'))->not->toBe('rgb(1, 2, 3)')
        ->and(boardStyle($page, '[data-column-root="in_progress"] .ff-tray', 'border-top-left-radius'))->toBe('5px');

    $pointer->press(boardCard($d))->glideTo('[data-column-root="todo"] .ff-tray', yFraction: 0.9);

    expect(boardStyle($page, '[data-column-root="todo"] .ff-tray', 'background-color'))->toBe('rgb(9, 8, 7)');

    $pointer->release();

    $grouped = boardPage('/modern/test-grouped-board?groupBy=priority');
    $grouped->script("document.querySelector('.ff-cell').style.setProperty('--ff-tray-bg', 'rgb(11, 12, 13)')");

    expect(boardStyle($grouped, '.ff-cell', 'background-color'))->toBe('rgb(11, 12, 13)');
});

test('the drag clone keeps tokens set on its own card and column', function () {
    [, $b, , $d] = boardSeed();
    $page = boardPage('/modern/test-board');
    $pointer = Pointer::on($page);

    $page->script(<<<'JS'
        (() => {
            const style = document.createElement('style');
            style.textContent = '.ff-board { --ff-card-bg: rgb(4, 5, 6); }';
            document.head.append(style);
            document.querySelector('[data-column-root="in_progress"]').style.setProperty('--ff-card-radius', '7px');
        })()
    JS);
    $page->script("document.querySelector('[data-card-id=\"{$d->id}\"]').style.setProperty('--ff-card-bg', 'rgb(10, 20, 30)')");

    $pointer->press(boardCard($d))->glideTo(boardCard($b), yFraction: 0.25);

    expect(boardStyle($page, 'body > .ff-card[data-dragging] > .ff-card-body', 'background-color'))->toBe('rgb(10, 20, 30)')
        ->and(boardStyle($page, 'body > .ff-card[data-dragging] > .ff-card-body', 'border-top-left-radius'))->toBe('7px');

    $pointer->release();
});

test('board icons render at one rem', function () {
    boardSeed('low');
    $page = boardPage('/modern/test-contract-board');

    expect(boardStyle($page, '.ff-column-icon', 'width'))->toBe('16px')
        ->and(boardStyle($page, '.ff-add-row-icon', 'width'))->toBe('16px');

    $lanes = boardPage('/modern/test-contract-board?groupBy=owner');

    expect(boardStyle($lanes, '.ff-lane-icon', 'width'))->toBe('16px');
});

test('modern assets load on an spa visit', function () {
    [$a, $b, $c, $d] = boardSeed();
    $page = boardPage('/modern/test-classic-board');
    $pointer = Pointer::on($page);
    $page->script('window.__spaVisit = true');

    $pointer->click('a[href$="/modern/test-board"]');
    $pointer->untilScript('document.querySelector(".ff-board") !== null');

    $page->assertScript('window.__spaVisit === true')
        ->assertScript('getComputedStyle(document.querySelector(".ff-tray")).backgroundColor !== "rgba(0, 0, 0, 0)"');

    $pointer->drag(boardCard($d), boardCard($b), 0.25);
    $pointer->untilEquals(fn () => boardStored('todo'), [$a->id, $d->id, $b->id, $c->id], 'the stored todo order');

    $page->assertNoJavaScriptErrors();
});

test('a classic board stays classic after a modern visit', function () {
    boardSeed();
    $probe = <<<'JS'
        (() => {
            const read = (selector) => {
                const style = getComputedStyle(document.querySelector(selector));

                return ['display', 'width', 'padding-top', 'background-color', 'border-top-left-radius', 'box-shadow', 'min-height']
                    .map((property) => style.getPropertyValue(property));
            };

            return JSON.stringify({
                column: read('[x-sortable]'),
                card: read('[x-sortable-item]'),
                modernElements: [...document.querySelectorAll('*')].filter((element) => [...element.classList].some((name) => name.startsWith('ff-'))).length,
                modernBehaviour: document.querySelector('[x-sortable]').closest('[x-data]')._x_dataStack.some((data) => 'configureSortable' in data),
            });
        })()
    JS;

    $baseline = boardPage('/modern/test-classic-board');
    $classic = json_decode($baseline->script($probe), true);

    $page = boardPage('/modern/test-board');
    $pointer = Pointer::on($page);
    $pointer->untilScript('document.querySelector(".ff-tray") !== null');
    $pointer->click('a[href$="/modern/test-classic-board"]');
    $pointer->untilScript('document.querySelector(".ff-board") === null && document.querySelector("[x-sortable]") !== null');

    $page->assertScript('[...document.styleSheets].some((sheet) => (sheet.href ?? "").includes("flowforge-modern.css"))');

    expect(json_decode($page->script($probe), true))->toBe($classic)
        ->and($classic['modernElements'])->toBe(0)
        ->and($classic['modernBehaviour'])->toBeFalse();
});

test('the lane header row stays visible while the lanes scroll', function () {
    foreach (range(1, 36) as $index) {
        Task::query()->create([
            'title' => "Card {$index}",
            'status' => 'todo',
            'priority' => ['low', 'medium', 'high'][$index % 3],
            'order_position' => ($index * 1000) . '.0000000000',
        ]);
    }

    $page = boardPage('/modern/test-grouped-board?groupBy=priority');
    $pointer = Pointer::on($page);
    $page->script('document.querySelector(".ff-lanes").scrollTop = 700');
    $page->assertScript('document.querySelector(".ff-lanes").scrollTop > 400')
        ->assertScript(<<<'JS'
            (() => {
                const lanes = document.querySelector('.ff-lanes').getBoundingClientRect();
                const heads = document.querySelector('.ff-lanes-heads').getBoundingClientRect();
                const topmost = document.elementFromPoint(heads.left + 40, heads.top + heads.height / 2);

                return Math.abs(heads.top - lanes.top) <= 1 && topmost.closest('.ff-lanes-heads') !== null;
            })()
        JS);
});

test('a card leaves room for an overlay scrollbar on both sides of its tray', function () {
    boardSeed();
    $page = boardPage('/modern/test-board');

    $page->assertScript(<<<'JS'
        (() => {
            const cards = document.querySelector('[data-column-id="todo"]').getBoundingClientRect();
            const card = document.querySelector('[data-column-id="todo"] > [data-card-id]').getBoundingClientRect();

            return card.left - cards.left === 12 && cards.right - card.right === 12;
        })()
    JS);
});

test('a full column and a collapsed rail carry their server-side states', function () {
    boardSeed();
    $page = boardPage('/modern/test-browser-board');

    $page->assertScript('document.querySelector("[data-column-root=\"todo\"]").hasAttribute("data-full")')
        ->assertScript('! document.querySelector("[data-column-root=\"in_progress\"]").hasAttribute("data-full")')
        ->assertScript('document.querySelector("[data-column-root=\"completed\"]").hasAttribute("data-collapsed")')
        ->assertScript('! document.querySelector("[data-column-root=\"todo\"]").hasAttribute("data-collapsed")');

    expect(boardCount($page, 'todo'))->toBe('3/3')
        ->and(boardStyle($page, '[data-column-root="todo"] .ff-count', 'color'))->not->toBe(boardStyle($page, '[data-column-root="in_progress"] .ff-count', 'color'))
        ->and(boardStyle($page, '[data-column-root="completed"]', 'width'))->toBe('48px')
        ->and(boardStyle($page, '[data-column-root="todo"]', 'width'))->toBe('300px');
});

test('the board never paints unstyled on a cold load', function () {
    boardSeed();
    $page = boardPage('/modern/test-classic-board');
    $pointer = Pointer::on($page);

    PageHandle::navigateWithInitScript($page, '/modern/test-board', boardTraySampler(5000));

    $pointer->untilScript('window.__trayBackgrounds.length >= 30');
    $backgrounds = $page->script('window.__trayBackgrounds');

    expect($backgrounds[0])->not->toBe('rgba(0, 0, 0, 0)')
        ->and($backgrounds[0])->toBe(end($backgrounds));
});

test('the board never paints unstyled on a repeat spa visit', function () {
    boardSeed();
    $page = boardPage('/modern/test-classic-board');
    $pointer = Pointer::on($page);

    $pointer->click('a[href$="/modern/test-board"]');
    $pointer->untilScript('document.querySelector(".ff-board") !== null');
    $pointer->click('a[href$="/modern/test-classic-board"]');
    $pointer->untilScript('document.querySelector(".ff-board") === null && document.querySelector("[x-sortable]") !== null');

    $page->script(boardTraySampler(20000));
    $pointer->click('a[href$="/modern/test-board"]');
    $pointer->untilScript('window.__trayBackgrounds.length >= 30');
    $backgrounds = $page->script('window.__trayBackgrounds');

    expect($backgrounds[0])->not->toBe('rgba(0, 0, 0, 0)')
        ->and($backgrounds[0])->toBe(end($backgrounds));

    $page->assertScript('document.head.querySelectorAll(\'link[href*="flowforge-modern.css"]\').length === 1')
        ->assertScript('document.querySelectorAll(\'link[href*="flowforge-modern.css"]\').length === 1');
});

test('a click that drifts a few pixels opens the card action instead of dragging', function () {
    [$a, $b, $c] = boardSeed();
    $page = boardPage('/modern/test-draggable-card-action-board');
    $pointer = Pointer::on($page);

    $pointer->press(boardCard($a) . ' .ff-card-body')->nudge(3, 2)->release();
    $pointer->untilScript("[...document.querySelectorAll('.fi-modal-window')].some((modal) => modal.checkVisibility())");

    expect(boardStored('todo'))->toBe([$a->id, $b->id, $c->id]);
});

test('double clicking a header collapses its column and clicking the rail expands it', function () {
    boardSeed();
    $page = boardPage('/modern/test-collapsible-board');
    $pointer = Pointer::on($page);
    $root = '[data-column-root="in_progress"]';

    $pointer->doubleClick("{$root} .ff-column-title");
    $pointer->untilScript("document.querySelector('{$root}').hasAttribute('data-collapsed')");

    expect(boardStyle($page, $root, 'width'))->toBe('48px')
        ->and($page->script('window.getSelection().toString()'))->toBe('');

    $pointer->click($root);
    $pointer->untilScript("! document.querySelector('{$root}').hasAttribute('data-collapsed')");

    expect(boardStyle($page, $root, 'width'))->toBe('300px');
});

test('enter and space on a focused rail expand it like a click', function (string $key) {
    boardSeed();
    $page = boardPage('/modern/test-collapsible-board');
    $pointer = Pointer::on($page);
    $root = '[data-column-root="in_progress"]';

    $pointer->doubleClick("{$root} .ff-column-title");
    $pointer->untilScript("document.querySelector('{$root}').hasAttribute('data-collapsed')");
    $page->script("document.querySelector('{$root}').focus()");

    expect($page->script("document.querySelector('{$root}').getAttribute('role')"))->toBe('button');

    $page->keys($root, $key);
    $pointer->untilScript("! document.querySelector('{$root}').hasAttribute('data-collapsed')");
})->with(['Enter', 'Space']);

test('enter on a focused rail under collapse all sends the single click after the double click window', function () {
    boardSeed();
    $page = boardPage('/modern/test-collapsed-all-board');
    $pointer = Pointer::on($page);
    $root = '[data-column-root="in_progress"]';

    $page->script("document.querySelector('{$root}').focus()");
    $page->keys($root, 'Enter');
    $pointer->untilScript("window.Alpine.\$data(document.querySelector('{$root}')).railToggledAt > 0");
});

test('a press on a rail that moves before release leaves the rail collapsed', function () {
    boardSeed();
    $page = boardPage('/modern/test-collapsible-board');
    $pointer = Pointer::on($page);
    $root = '[data-column-root="completed"]';

    $pointer->press($root)->nudge(0, 30)->release()->wait(600);

    expect($page->script("document.querySelector('{$root}').hasAttribute('data-collapsed')"))->toBeTrue();

    $pointer->click($root);
    $pointer->untilScript("! document.querySelector('{$root}').hasAttribute('data-collapsed')");
});

test('double clicking the add card button leaves the column expanded', function () {
    boardSeed();
    $page = boardPage('/modern/test-collapsible-board');
    $pointer = Pointer::on($page);
    $root = '[data-column-root="todo"]';

    $page->script("document.querySelector('{$root} .ff-column-actions button').dispatchEvent(new MouseEvent('dblclick', { bubbles: true }))");
    $pointer->wait(600);

    expect($page->script("document.querySelector('{$root}').hasAttribute('data-collapsed')"))->toBeFalse();
});

test('the add card spinner stays in its own column after a column is inserted before it', function () {
    boardSeed();
    $page = boardPage('/modern/test-collapsible-board');

    $page->script("Livewire.find(document.querySelector('[data-column-root]').closest('[wire\\\\:id]').getAttribute('wire:id')).\$set('showAllColumns', true)");
    $page->assertSee('Hidden Column');
    boardHoldUpdates($page);
    $page->script("document.querySelector('[data-column-root=\"in_progress\"] .ff-add-row').click()");
    Pointer::on($page)->wait(400);

    expect($page->script(<<<'JS'
        [...document.querySelectorAll('.fi-loading-indicator')]
            .filter((spinner) => spinner.getClientRects().length > 0)
            .map((spinner) => spinner.closest('[data-column-root]')?.dataset.columnRoot)
    JS))->toBe(['in_progress']);

    boardReleaseUpdates($page);
});

test('a collapsed column widens while a card hovers it and accepts the drop', function () {
    [$a] = boardSeed();
    $page = boardPage('/modern/test-collapsible-board');
    $pointer = Pointer::on($page);
    $root = '[data-column-root="completed"]';

    expect(boardStyle($page, $root, 'width'))->toBe('48px');

    $pointer->press(boardCard($a))->glideTo($root);

    expect(boardStyle($page, $root, 'width'))->toBe('300px');

    $pointer->release();
    $pointer->untilEquals(fn () => Task::query()->find($a->id)->status, 'completed', 'the moved card status');
    $pointer->untilEquals(fn () => boardStyle($page, $root, 'width'), '48px', 'the rail width after the drop');
});

test('every collapsed rail starts at the same top and none draws an add card button', function () {
    boardSeed();
    $page = boardPage('/modern/test-collapsed-all-board');

    $tops = $page->script('[...document.querySelectorAll(".ff-column[data-collapsed] .ff-tray")].map((tray) => tray.getBoundingClientRect().top)');
    $labelTops = $page->script('[...document.querySelectorAll(".ff-column[data-collapsed] .ff-column-heading")].map((heading) => Math.round(heading.getBoundingClientRect().top))');

    expect($tops)->toHaveCount(3)
        ->and(array_unique($tops))->toHaveCount(1)
        ->and(array_unique($labelTops))->toHaveCount(1)
        ->and($page->script('document.querySelectorAll(".ff-column[data-collapsed] .ff-column-actions, .ff-column[data-collapsed] .ff-add-slot").length'))->toBe(0);
});

test('double clicking a collapsed rail expands it', function () {
    boardSeed();
    $page = boardPage('/modern/test-collapsible-board');
    $pointer = Pointer::on($page);
    $root = '[data-column-root="completed"]';

    $pointer->doubleClick("{$root} .ff-column-title");
    $pointer->untilScript("! document.querySelector('{$root}').hasAttribute('data-collapsed')");
    $pointer->wait(600);

    expect($page->script("document.querySelector('{$root}').hasAttribute('data-collapsed')"))->toBeFalse();
});

test('double clicking the column actions trigger leaves the column expanded', function () {
    boardSeed();
    $page = boardPage('/modern/test-collapsible-board');
    $pointer = Pointer::on($page);
    $root = '[data-column-root="todo"]';

    $pointer->doubleClick("{$root} .ff-column-actions .fi-dropdown-trigger button");
    $pointer->wait(600);

    expect($page->script("document.querySelector('{$root}').hasAttribute('data-collapsed')"))->toBeFalse();
});

test('clicking a header opens its menu at once', function (string $column, string $label) {
    boardSeed();
    $page = boardPage('/modern/test-menu-board');
    $pointer = Pointer::on($page);
    $root = "[data-column-root=\"{$column}\"]";

    $pointer->click("{$root} .ff-column-heading");
    $pointer->untilScript("document.querySelector('{$root} .fi-dropdown-panel').style.display === 'block'");

    expect($page->script("document.querySelector('{$root} .fi-dropdown-panel').innerText"))->toContain("Block for {$label}")->toContain('Archive column');
})->with([['todo', 'To Do'], ['in_progress', 'In Progress']]);

test('clicking the header of a column cut off at the board edge scrolls the column fully into view', function (string $column, int $scrollLeft) {
    boardSeed();
    $page = boardPage('/modern/test-menu-board')->resize(520, 800);
    $pointer = Pointer::on($page);
    $root = "[data-column-root=\"{$column}\"]";
    $inside = <<<JS
        (() => {
            const board = document.querySelector('.ff-columns');
            const style = getComputedStyle(board);
            const edge = board.getBoundingClientRect().left + board.clientLeft;
            const column = document.querySelector('{$root}').getBoundingClientRect();

            return Math.round(column.left) >= Math.round(edge + parseFloat(style.paddingLeft))
                && Math.round(column.right) <= Math.round(edge + board.clientWidth - parseFloat(style.paddingRight));
        })()
    JS;

    $page->script("document.querySelector('.ff-columns').scrollLeft = {$scrollLeft}");

    expect($page->script($inside))->toBeFalse();

    $pointer->click("{$root} .ff-column-heading");
    $pointer->untilScript("document.querySelector('{$root} .fi-dropdown-panel').style.display === 'block'");
    $pointer->untilScript($inside);
})->with([
    'cut off at the right' => ['in_progress', 0],
    'cut off at the left' => ['todo', 24],
]);

test('double clicking a header with a menu leaves the menu open and the column expanded', function (string $path) {
    boardSeed();
    $page = boardPage($path);
    $pointer = Pointer::on($page);
    $root = '[data-column-root="todo"]';

    $pointer->doubleClick("{$root} .ff-column-heading", 120)->wait(600);

    expect($page->script("document.querySelector('{$root} .fi-dropdown-panel').style.display"))->toBe('block')
        ->and($page->script("document.querySelector('{$root}').hasAttribute('data-collapsed')"))->toBeFalse();
})->with(['/modern/test-menu-board', '/modern/test-menu-static-board']);

test('double clicking a column\'s empty space collapses it and a card leaves it open', function () {
    [, , , $card] = boardSeed();
    $page = boardPage('/modern/test-menu-board');
    $pointer = Pointer::on($page);
    $root = '[data-column-root="in_progress"]';

    $pointer->doubleClick(boardCard($card), 120)->wait(600);

    expect($page->script("document.querySelector('{$root}').hasAttribute('data-collapsed')"))->toBeFalse();

    $pointer->doubleClick("{$root} .ff-cards", 120);
    $pointer->untilScript("document.querySelector('{$root}').hasAttribute('data-collapsed')");

    $pointer->doubleClick($root, 120)->wait(800);

    expect($page->script("document.querySelector('{$root}').hasAttribute('data-collapsed')"))->toBeFalse();
});

test('double clicking an empty lane cell collapses its column', function () {
    boardSeed('high');
    $page = boardPage('/modern/test-collapsible-grouped-board?groupBy=priority');
    $pointer = Pointer::on($page);

    $pointer->doubleClick('.ff-cell-cards[data-column-id="in_progress"][data-lane-id="high"]', 120);
    $pointer->untilScript("document.querySelector('.ff-lanes-heads [data-column-root=\"in_progress\"]').hasAttribute('data-collapsed')");
});

test('a header click opens the menu over its column with the marked field focused', function () {
    boardSeed();
    $page = boardPage('/modern/test-menu-board');
    $pointer = Pointer::on($page);
    $root = '[data-column-root="todo"]';

    $pointer->click("{$root} .ff-column-heading");
    $pointer->untilScript("document.activeElement.matches('{$root} .ff-test-menu-input')");

    $geometry = $page->script(<<<JS
        (() => {
            const column = document.querySelector('{$root}').getBoundingClientRect();
            const panel = document.querySelector('{$root} .fi-dropdown-panel').getBoundingClientRect();

            return [column.left - panel.left, column.top - panel.top, panel.width - column.width];
        })()
    JS);

    expect($geometry)->toBe([0, 0, 0])
        ->and($page->script('document.activeElement.selectionStart'))->toBe(7);
});

test('releasing a header drag does not open the menu', function (string $column) {
    boardSeed();
    $page = boardPage('/modern/test-menu-board');
    $pointer = Pointer::on($page);
    $root = "[data-column-root=\"{$column}\"]";

    $pointer->press("{$root} .ff-column-heading")->nudge(40, 0)->release()->wait(400);

    expect($page->script("document.querySelector('{$root} .fi-dropdown-panel').style.display"))->not->toBe('block');
})->with(['todo', 'in_progress']);

test('a column expanded from its rail opens its menu on click and not on a drag', function () {
    boardSeed();
    $page = boardPage('/modern/test-menu-board');
    $pointer = Pointer::on($page);
    $root = '[data-column-root="completed"]';

    $pointer->click($root);
    $pointer->untilScript("! document.querySelector('{$root}').hasAttribute('data-collapsed')");
    $pointer->untilScript("Boolean(document.querySelector('{$root} .fi-dropdown-panel'))");

    $pointer->press("{$root} .ff-column-heading")->nudge(40, 0)->release()->wait(400);

    expect($page->script("document.querySelector('{$root} .fi-dropdown-panel').style.display"))->not->toBe('block');

    $pointer->click("{$root} .ff-column-heading");
    $pointer->untilScript("document.querySelector('{$root} .fi-dropdown-panel').style.display === 'block'");
});

test('a board update leaves an open menu open', function () {
    boardSeed();
    $page = boardPage('/modern/test-menu-board');
    $pointer = Pointer::on($page);
    $root = '[data-column-root="todo"]';

    $pointer->click("{$root} .ff-column-heading");
    $pointer->untilScript("document.querySelector('{$root} .fi-dropdown-panel').style.display === 'block'");
    $page->script('Livewire.first().$refresh()');
    $pointer->wait(1000);

    expect($page->script("document.querySelector('{$root} .fi-dropdown-panel').style.display"))->toBe('block');
});

test('double clicking a word in the menu input selects it and leaves the column expanded', function () {
    boardSeed();
    $page = boardPage('/modern/test-menu-board');
    $pointer = Pointer::on($page);
    $root = '[data-column-root="todo"]';

    $pointer->click("{$root} .ff-column-heading");
    $pointer->untilScript("document.querySelector('{$root} .fi-dropdown-panel').style.display === 'block'");
    $pointer->doubleClick("{$root} .ff-test-menu-input");
    $pointer->wait(600);

    expect($page->script('document.activeElement.value.substring(document.activeElement.selectionStart, document.activeElement.selectionEnd)'))->toBe('Backlog')
        ->and($page->script("document.querySelector('{$root}').hasAttribute('data-collapsed')"))->toBeFalse();
});

test('double clicking a lane head collapses its column and clicking the rail expands it', function () {
    boardSeed('high');
    $page = boardPage('/modern/test-collapsible-grouped-board?groupBy=priority');
    $pointer = Pointer::on($page);
    $root = '.ff-lanes-heads [data-column-root="todo"]';

    expect($page->script("document.querySelectorAll('.ff-lanes-heads [data-column-root=\"in_progress\"][data-collapsed]').length"))->toBe(1);

    $pointer->doubleClick("{$root} .ff-column-title");
    $pointer->untilScript("document.querySelector('{$root}').hasAttribute('data-collapsed')");

    expect(boardStyle($page, $root, 'width'))->toBe('48px')
        ->and($page->script("document.querySelector('.ff-cell[data-collapsed] .ff-count').innerText.trim()"))->toBe('3');

    $pointer->click($root);
    $pointer->untilScript("! document.querySelector('{$root}').hasAttribute('data-collapsed')");

    expect(boardStyle($page, $root, 'width'))->toBe('300px');
});

test('a collapsed column in lanes opens while a card is dragged and takes the drop', function () {
    [$a] = boardSeed('high');
    $page = boardPage('/modern/test-collapsible-grouped-board?groupBy=priority');
    $pointer = Pointer::on($page);
    $cell = '[data-lane-id="high"][data-column-id="in_progress"]';
    $width = "Math.round(document.querySelector('{$cell}').closest('.ff-cell').getBoundingClientRect().width)";

    expect($page->script($width))->toBeLessThan(100);

    $pointer->press(boardCard($a))->nudge(30, 30);
    $pointer->untilScript("document.documentElement.classList.contains('ff-dragging')");
    $pointer->glideTo($cell);

    expect($page->script($width))->toBeGreaterThan(250);

    $pointer->release();
    $pointer->untilEquals(fn () => Task::query()->find($a->id)->status, 'in_progress', 'the moved card status');
    $pointer->untilEquals(fn () => $page->script($width) < 100, true, 'the cell track after the drop');

    expect(Task::query()->find($a->id)->priority)->toBe('high');
});

test('collapsing a lane column keeps the heads row height, also while a card is dragged', function () {
    boardSeed('high');
    $page = boardPage('/modern/test-collapsible-grouped-board?groupBy=priority');
    $pointer = Pointer::on($page);
    $height = "document.querySelector('.ff-lanes-heads').offsetHeight";
    $rail = '.ff-lanes-heads [data-column-root="in_progress"]';
    $root = '.ff-lanes-heads [data-column-root="todo"]';

    $pointer->click($rail);
    $pointer->untilScript("! document.querySelector('{$rail}').hasAttribute('data-collapsed')");
    $restingHeight = $page->script($height);

    $pointer->wait(600);
    $pointer->doubleClick("{$root} .ff-column-title");
    $pointer->untilScript("document.querySelector('{$root}').hasAttribute('data-collapsed')");

    expect($page->script($height))->toBe($restingHeight);

    $pointer->press('[data-lane-id="high"][data-column-id="in_progress"] [data-card-id]')->nudge(30, 30);
    $pointer->untilScript("document.documentElement.classList.contains('ff-dragging')");

    expect($page->script($height))->toBe($restingHeight);

    $pointer->release();
});

test('a limited collapsed lane head keeps its dot and count inside the rail', function () {
    boardSeed('high');

    foreach (range(1, 12) as $index) {
        Task::query()->create([
            'title' => "Extra {$index}",
            'status' => 'in_progress',
            'order_position' => (2000 + $index * 1000) . '.0000000000',
            'priority' => 'high',
        ]);
    }

    $page = boardPage('/modern/test-collapsible-grouped-board?groupBy=priority');
    $heading = '.ff-lanes-heads [data-column-root="in_progress"][data-collapsed] .ff-column-heading';

    expect($page->script("document.querySelector('{$heading}').innerText.trim()"))->toContain('13/20')
        ->and($page->script("document.querySelector('{$heading}').scrollWidth"))->toBeLessThanOrEqual(40);
});

test('an unbreakable card title wraps inside the title box and clear of the hover actions', function () {
    $task = Task::query()->create([
        'title' => 'https://github.com/llyapashayan20/c3-engine',
        'status' => 'todo',
        'order_position' => '500.0000000000',
        'priority' => 'medium',
    ]);
    $page = boardPage('/modern/test-add-column-board');
    $title = boardCard($task) . ' .ff-card-title';

    $overflow = $page->script("(() => { const title = document.querySelector('{$title}'); const box = title.getBoundingClientRect(); const limit = box.right - parseFloat(getComputedStyle(title).paddingInlineEnd); const range = document.createRange(); range.selectNodeContents(title); return Math.max(...[...range.getClientRects()].map((line) => line.right - limit)); })()");

    expect($overflow)->toBeLessThanOrEqual(0.5);
});

test('clicking the add column tile, typing a name and pressing enter adds the column', function () {
    boardSeed();
    $page = boardPage('/modern/test-add-column-board');
    $pointer = Pointer::on($page);
    $input = '.ff-add-column-input';

    $pointer->click('.ff-add-column-button');
    $pointer->untilScript("document.activeElement === document.querySelector('{$input}')");
    $page->type($input, 'Won');
    $page->keys($input, 'Enter');
    $pointer->untilScript("document.querySelectorAll('[data-column-root=\"Won\"]').length === 1");
    $pointer->untilScript("document.querySelector('{$input}').offsetParent === null");

    expect($page->script("document.querySelector('{$input}').value"))->toBe('');
});

test('escape cancels the add column input without calling the host', function () {
    boardSeed();
    $page = boardPage('/modern/test-add-column-board');
    $pointer = Pointer::on($page);
    $input = '.ff-add-column-input';

    $pointer->click('.ff-add-column-button');
    $pointer->untilScript("document.activeElement === document.querySelector('{$input}')");
    $page->type($input, 'Won');
    $page->keys($input, 'Escape');
    $pointer->untilScript("document.querySelector('{$input}').offsetParent === null");
    $pointer->wait(400);

    expect($page->script("document.querySelectorAll('[data-column-root]').length"))->toBe(3)
        ->and($page->script("document.querySelector('{$input}').value"))->toBe('');
});

test('a blank add column name shows its error under the input and keeps it open', function () {
    boardSeed();
    $page = boardPage('/modern/test-add-column-board');
    $pointer = Pointer::on($page);
    $input = '.ff-add-column-input';

    $pointer->click('.ff-add-column-button');
    $pointer->untilScript("document.activeElement === document.querySelector('{$input}')");
    $page->keys($input, 'Enter');
    $pointer->untilScript("document.querySelector('.ff-add-column-error')?.offsetParent !== null && document.querySelector('.ff-add-column-error') !== null");

    expect($page->script("document.querySelector('{$input}').offsetParent !== null"))->toBeTrue();
});

test('the add column tile is a square at the column header level on a flat board', function () {
    boardSeed();
    $page = boardPage('/modern/test-add-column-board');

    $box = $page->script("(() => { const tile = document.querySelector('.ff-add-column-button').getBoundingClientRect(); const column = document.querySelector('.ff-column').getBoundingClientRect(); return [tile.width, tile.height, tile.top - column.top]; })()");

    expect($box[0])->toBeGreaterThan(44)->toBeLessThan(52)
        ->and($box[1])->toBeGreaterThan(44)->toBeLessThan(52)
        ->and(abs($box[2]))->toBeLessThan(1.5);
});

test('the add column swatches move by arrow keys, pick with enter and close with escape back on the dot', function () {
    boardSeed();
    $page = boardPage('/modern/test-add-column-colors-board');
    $pointer = Pointer::on($page);

    $pointer->click('.ff-add-column-button');
    $pointer->untilScript("document.activeElement === document.querySelector('.ff-add-column-input')");
    $pointer->click('.ff-add-column-dot');
    $pointer->untilScript("document.activeElement?.getAttribute('role') === 'radio'");

    $page->keys('.ff-swatch[tabindex="0"]', 'ArrowRight');
    $pointer->untilScript("document.activeElement.dataset.swatch === 'blue'");
    $page->keys('.ff-swatch[tabindex="0"]', 'Enter');
    $pointer->untilScript("document.querySelector('.ff-swatches').offsetParent === null");

    expect($page->script("document.querySelector('.ff-add-column-dot').style.getPropertyValue('--color-500')"))->not->toBe('')
        ->and($page->script("document.querySelector('.ff-swatch[data-swatch=\"blue\"]').getAttribute('aria-checked')"))->toBe('true');

    $pointer->click('.ff-add-column-dot');
    $pointer->untilScript("document.activeElement?.getAttribute('role') === 'radio'");
    $page->keys('.ff-swatch[tabindex="0"]', 'Escape');
    $pointer->untilScript("document.querySelector('.ff-swatches').offsetParent === null");

    expect($page->script('document.activeElement === document.querySelector(".ff-add-column-dot")'))->toBeTrue()
        ->and($page->script("document.querySelector('.ff-add-column-ghost').offsetParent !== null"))->toBeTrue();
});

test('the add column tile sits in the lane heads and its form opens on top of the lanes', function () {
    boardSeed('high');
    $page = boardPage('/modern/test-add-column-grouped-board?groupBy=priority');
    $pointer = Pointer::on($page);
    $tile = <<<'JS'
        (() => {
            const heads = document.querySelector('.ff-lanes-heads').getBoundingClientRect();
            const column = document.querySelector('.ff-lanes-heads .ff-column').getBoundingClientRect();
            const tile = document.querySelector('.ff-add-column-button').getBoundingClientRect();

            return [tile.left >= heads.left - 0.5, tile.right <= heads.right + 0.5, tile.top >= heads.top - 0.5, tile.bottom <= heads.bottom + 0.5, Math.abs(tile.top - column.top) < 1.5];
        })()
    JS;

    expect($page->script($tile))->toBe([true, true, true, true, true]);

    $pointer->click('.ff-add-column-button');
    $pointer->untilScript("document.activeElement === document.querySelector('.ff-add-column-input')");

    $reachable = <<<'JS'
        (() => {
            const lanes = document.querySelector('.ff-lanes');

            if (Math.abs(lanes.scrollLeft - (lanes.scrollWidth - lanes.clientWidth)) >= 1) {
                return false;
            }

            const input = document.querySelector('.ff-add-column-input').getBoundingClientRect();

            return document.elementFromPoint(input.left + input.width / 2, input.top + input.height / 2) === document.querySelector('.ff-add-column-input');
        })()
    JS;

    expect($page->script($reachable))->toBeTrue();
});

test('opening the add column form scrolls the new column and the tile into the board', function () {
    boardSeed();
    $page = boardPage('/modern/test-add-column-board');
    $pointer = Pointer::on($page);

    $page->script("document.querySelector('.ff-columns').style.width = '700px'");
    $page->script("const columns = document.querySelector('.ff-columns'); columns.scrollLeft = columns.scrollWidth");
    $pointer->click('.ff-add-column-button');
    $pointer->untilScript("document.activeElement === document.querySelector('.ff-add-column-input')");

    expect($page->script(<<<'JS'
        (() => {
            const board = document.querySelector('.ff-columns').getBoundingClientRect();
            const ghost = document.querySelector('.ff-add-column-ghost').getBoundingClientRect();
            const tile = document.querySelector('.ff-add-column-button').getBoundingClientRect();

            const columns = document.querySelector('.ff-columns');

            return ghost.left >= board.left - 0.5 && tile.right <= board.right + 0.5 && Math.abs(columns.scrollLeft - (columns.scrollWidth - columns.clientWidth)) < 1;
        })()
    JS))->toBeTrue();
});

test('the add column form opens as a column before the tile and an outside click closes it', function () {
    boardSeed();
    $page = boardPage('/modern/test-add-column-board');
    $pointer = Pointer::on($page);

    $pointer->click('.ff-add-column-button');
    $pointer->untilScript("document.activeElement === document.querySelector('.ff-add-column-input')");

    $geometry = $page->script(<<<'JS'
        (() => {
            const column = document.querySelector('.ff-columns > .ff-column').getBoundingClientRect();
            const ghost = document.querySelector('.ff-add-column-ghost').getBoundingClientRect();
            const tile = document.querySelector('.ff-add-column-button').getBoundingClientRect();

            return [Math.round(ghost.width) === Math.round(column.width), Math.abs(ghost.height - column.height) < 1.5, tile.left > ghost.right, getComputedStyle(document.querySelector('.ff-add-column-button')).visibility];
        })()
    JS);

    expect($geometry)->toBe([true, true, true, 'visible']);

    $page->script("document.querySelector('.ff-add-column-input').value = 'Draft'");
    $page->script("document.querySelector('.ff-columns').scrollLeft = 0");
    $pointer->click('[data-column-root="todo"] .ff-column-title');
    $pointer->untilScript("getComputedStyle(document.querySelector('.ff-add-column-ghost')).display === 'none'");
});

test('the add column tile leaves the lane heads row height unchanged', function () {
    boardSeed('high');
    $height = "document.querySelector('.ff-lanes-heads').offsetHeight";

    $without = boardPage('/modern/test-grouped-board?groupBy=priority')->script($height);
    $page = boardPage('/modern/test-add-column-grouped-board?groupBy=priority');

    expect($page->script($height))->toBe($without);
});

test('pressing enter twice quickly adds the column once', function () {
    boardSeed();
    $page = boardPage('/modern/test-add-column-board');
    $pointer = Pointer::on($page);
    $input = '.ff-add-column-input';

    $pointer->click('.ff-add-column-button');
    $pointer->untilScript("document.activeElement === document.querySelector('{$input}')");
    $page->type($input, 'Won');
    $page->script(<<<'JS'
        (() => {
            window.__addCalls = 0;

            window.Livewire.hook('commit', ({ commit }) => {
                window.__addCalls += (commit.calls ?? []).filter((call) => call.method === 'addBoardColumn').length;
            });
        })()
    JS);
    $page->script(<<<'JS'
        (async () => {
            const form = document.querySelector('.ff-add-column-form');

            form.requestSubmit();
            await new Promise((resolve) => setTimeout(resolve, 20));
            form.requestSubmit();
        })()
    JS);
    $pointer->untilScript("document.querySelectorAll('[data-column-root=\"Won\"]').length >= 1");
    $pointer->wait(600);

    expect($page->script("document.querySelectorAll('[data-column-root=\"Won\"]').length"))->toBe(1)
        ->and($page->script('window.__addCalls'))->toBe(1);
});

test('a host rejection shows under the input, hides while the next submit is pending, and a valid name then adds the column', function () {
    boardSeed();
    $page = boardPage('/modern/test-add-column-board');
    $pointer = Pointer::on($page);
    $input = '.ff-add-column-input';
    $error = '.ff-add-column-error';

    $pointer->click('.ff-add-column-button');
    $pointer->untilScript("document.activeElement === document.querySelector('{$input}')");
    $page->type($input, 'Lost');
    $page->keys($input, 'Enter');
    $pointer->untilScript("document.querySelector('{$error}')?.offsetParent !== null && document.querySelector('{$error}') !== null");

    expect($page->script("document.querySelector('{$error}').innerText.trim()"))->toBe('Taken');

    boardHoldUpdates($page);
    $page->type($input, 'Won');
    $page->keys($input, 'Enter');
    $pointer->wait(300);

    expect($page->script("document.querySelector('{$error}') === null || document.querySelector('{$error}').offsetParent === null"))->toBeTrue();

    boardReleaseUpdates($page);
    $pointer->untilScript("document.querySelectorAll('[data-column-root=\"Won\"]').length === 1");
    $pointer->untilScript("document.querySelector('{$input}').offsetParent === null");
});

test('reopening the add column input after escape shows no stale error', function () {
    boardSeed();
    $page = boardPage('/modern/test-add-column-board');
    $pointer = Pointer::on($page);
    $input = '.ff-add-column-input';
    $error = '.ff-add-column-error';

    $pointer->click('.ff-add-column-button');
    $pointer->untilScript("document.activeElement === document.querySelector('{$input}')");
    $page->type($input, 'Lost');
    $page->keys($input, 'Enter');
    $pointer->untilScript("document.querySelector('{$error}')?.offsetParent !== null && document.querySelector('{$error}') !== null");
    $page->keys($input, 'Escape');
    $pointer->untilScript("document.querySelector('{$input}').offsetParent === null");
    $pointer->click('.ff-add-column-button');
    $pointer->untilScript("document.activeElement === document.querySelector('{$input}')");

    expect($page->script("document.querySelector('{$error}') === null || document.querySelector('{$error}').offsetParent === null"))->toBeTrue();
});

test('the add column tile in lanes adds a column and every lane gets its cell', function () {
    boardSeed('high');
    Task::query()->create(['title' => 'Low one', 'status' => 'todo', 'order_position' => '9000.0000000000', 'priority' => 'low']);
    $page = boardPage('/modern/test-add-column-grouped-board?groupBy=priority');
    $pointer = Pointer::on($page);
    $input = '.ff-add-column-input';

    $pointer->click('.ff-add-column-button');
    $pointer->untilScript("document.activeElement === document.querySelector('{$input}')");
    $page->type($input, 'Won');
    $page->keys($input, 'Enter');
    $pointer->untilScript("document.querySelectorAll('.ff-lanes-heads [data-column-root=\"Won\"]').length === 1");

    expect($page->script("document.querySelectorAll('.ff-cell').length"))->toBe(2 * 3)
        ->and($page->script("document.querySelectorAll('[data-column-id=\"Won\"]').length"))->toBe(2);
});

test('a board that remembers its position reopens where it was scrolled', function (string $path, string $board, string $column, ?string $layout) {
    boardFill('todo', 20);
    $page = boardPage($path)->resize(640, 600);
    $pointer = Pointer::on($page);

    if ($layout !== null) {
        PageHandle::navigateWithInitScript($page, $path, $layout);
    }

    boardScrollTo($page, $board, 180, 0);
    boardScrollTo($page, $column, 0, 60);
    $pointer->untilScript(boardRemembered(), 'board=180,0 column:todo=0,60');

    $page->refresh();
    $pointer->untilEquals(fn () => boardScrolled($page, $board), [180, 0], 'the board scroll after a reload');

    expect(boardScrolled($page, $column))->toBe([0, 60])
        ->and($page->script("Object.keys(sessionStorage).filter((key) => key.startsWith('flowforge:position:') && key.endsWith(':{$path}')).length"))->toBe(1);

    $page->assertNoJavaScriptErrors();
})->with([
    'modern' => ['/modern/test-remember-position-board', '.ff-columns', '.ff-cards[data-column-id="todo"]', null],
    'classic' => ['/modern/test-classic-remember-position-board', '.flowforge-columns', '.flowforge-column-content[data-column-id="todo"]', boardClassicLayout()],
]);

test('a remembered position survives leaving the board and coming back on an spa visit', function (string $return) {
    boardFill('todo', 20);
    $page = boardPage('/modern/test-remember-position-board')->resize(640, 600);
    $pointer = Pointer::on($page);
    $board = '.ff-columns';
    $column = '.ff-cards[data-column-id="todo"]';
    $page->script('window.__spaVisit = true');

    boardScrollTo($page, $board, 180, 0);
    boardScrollTo($page, $column, 0, 140);
    $pointer->untilScript(boardRemembered(), 'board=180,0 column:todo=0,140');

    $page->script("window.Livewire.navigate('/modern/test-board')");
    $pointer->untilScript("location.pathname === '/modern/test-board' && document.querySelector('.ff-board:not([data-remember-position])') !== null");

    expect(boardScrolled($page, $board))->toBe([0, 0]);

    $page->script($return);
    $pointer->untilEquals(fn () => boardScrolled($page, $board), [180, 0], 'the board scroll after coming back');

    expect(boardScrolled($page, $column))->toBe([0, 140]);

    $page->assertScript('window.__spaVisit === true')
        ->assertNoJavaScriptErrors();
})->with([
    'a new visit' => ["window.Livewire.navigate('/modern/test-remember-position-board')"],
    'the back button' => ['history.back()'],
]);

test('a position scrolled just before the board goes away is still stored', function (string $leave) {
    boardSeed();
    $page = boardPage('/modern/test-remember-position-board')->resize(640, 600);
    $remembered = boardRemembered();

    $stored = $page->script(<<<JS
        (async () => {
            const board = document.querySelector('.ff-columns');
            const remembered = () => {$remembered};

            board.scrollTo({ left: 180, behavior: 'instant' });
            await new Promise((resolve) => board.addEventListener('scroll', resolve, { once: true }));

            const before = remembered();

            {$leave};

            return [before, remembered()];
        })()
    JS);

    expect($stored)->toBe(['', 'board=180,0']);
})->with([
    'on an spa visit' => ["window.Alpine.destroyTree(document.querySelector('.ff-board'))"],
    'on a page load' => ["window.dispatchEvent(new Event('pagehide'))"],
]);

test('a board grouped into lanes remembers how far it was scrolled both ways', function () {
    boardFill('todo', 36);
    $page = boardPage('/modern/test-remember-position-board?groupBy=priority')->resize(640, 600);
    $pointer = Pointer::on($page);

    boardScrollTo($page, '.ff-lanes', 150, 200);
    $pointer->untilScript(boardRemembered(), 'lanes=150,200');

    $page->refresh();
    $pointer->untilEquals(fn () => boardScrolled($page, '.ff-lanes'), [150, 200], 'the lanes scroll after a reload');
});

test('a board without rememberPosition stores no position', function () {
    boardFill('todo', 20);
    $page = boardPage('/modern/test-grouped-board')->resize(520, 600);
    $pointer = Pointer::on($page);

    boardScrollTo($page, '.ff-columns', 80, 0);
    boardScrollTo($page, '.ff-cards[data-column-id="todo"]', 0, 140);
    $pointer->untilEquals(fn () => boardScrolled($page, '.ff-columns'), [80, 0], 'the board scroll');
    $page->script('new Promise((resolve) => setTimeout(resolve, 400))');

    expect($page->script(boardRemembered()))->toBe('');
});
