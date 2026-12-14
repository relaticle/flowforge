<?php

declare(strict_types=1);

namespace Relaticle\Flowforge\Tests\Fixtures\Modern;

use Relaticle\Flowforge\Board;

class TestRememberPositionBoard extends TestGroupedBoard
{
    public array $addedColumns = ['review', 'done'];

    public bool $rememberPosition = true;

    public function board(Board $board): Board
    {
        return parent::board($board)->rememberPosition($this->rememberPosition);
    }
}
