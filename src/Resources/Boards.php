<?php

namespace HueFold\Laravel\Resources;

/**
 * Whiteboards.
 *
 * A board is a design in the whiteboard editor mode, but it keeps its own
 * revisioned save: designs()->applyOperations() refuses a board outright and
 * points here, because the operation log would skip the board's revision and
 * clobber anyone who has it open. Read, then save against the revision you
 * read.
 *
 * Items are sticky, text, shape, frame and connector; pen strokes are drawn
 * by hand in the app, never here. Shapes are rect, round, ellipse, diamond
 * and triangle. One call may carry up to 2000 items.
 *
 * Every call answers 404 while the whiteboard mode is switched off.
 */
class Boards extends Resource
{
    /** How many items one call may add, change or remove. */
    public const MAX_ITEMS_PER_CALL = 2000;

    /**
     * Make a board, optionally with items already on it. Items with no x/y
     * are laid out in rows, or in a grid inside their frame.
     */
    public function create(array $params = []): array
    {
        return $this->client->data('POST', '/boards', body: $params);
    }

    /**
     * A board's title, its current revision, and every item on it. Keep the
     * revision: update() needs it.
     */
    public function get(string $boardId): array
    {
        return $this->client->data('GET', '/boards/'.self::id($boardId));
    }

    /**
     * Add, change and remove items in one save. People with the board open
     * see it happen.
     *
     * $baseRevision is the revision you read. If the board has moved on,
     * nothing is saved and the answer is a conflict carrying the current
     * revision — read again and reapply rather than retrying blindly.
     *
     * @param  array  $changes  add, change and remove, as the board contract names them.
     */
    public function update(string $boardId, int $baseRevision, array $changes = []): array
    {
        return $this->client->data('PATCH', '/boards/'.self::id($boardId),
            body: ['base_revision' => $baseRevision] + $changes);
    }
}
