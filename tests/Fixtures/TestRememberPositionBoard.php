<?php

declare(strict_types=1);

namespace Relaticle\Flowforge\Tests\Fixtures;

use Relaticle\Flowforge\Board;

class TestRememberPositionBoard extends TestBoard
{
    public bool $showAllColumns = true;

    public bool $rememberPosition = true;

    public function board(Board $board): Board
    {
        return parent::board($board)->rememberPosition($this->rememberPosition);
    }
}
