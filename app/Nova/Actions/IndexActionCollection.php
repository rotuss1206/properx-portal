<?php

namespace App\Nova\Actions;

use Laravel\Nova\Actions\ActionCollection;

/**
 * The actions offered for the current selection on a list, with counts that do not depend on
 * that selection (App\Nova\Resource::availableActionsOnIndex).
 *
 * @template TKey of array-key
 * @template TValue of \Laravel\Nova\Actions\Action
 *
 * @extends ActionCollection<TKey, TValue>
 */
class IndexActionCollection extends ActionCollection
{
    /**
     * @var array{sole: int, standalone: int, resource: int}|null
     */
    public ?array $listCounts = null;

    public function countsByTypeOnIndex(): array
    {
        return $this->listCounts ?? parent::countsByTypeOnIndex();
    }
}
