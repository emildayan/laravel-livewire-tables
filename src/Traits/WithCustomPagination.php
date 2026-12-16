<?php

namespace Rappasoft\LaravelLivewireTables\Traits;

use Livewire\WithPagination;

/**
 * Trait WithCustomPagination.
 */
trait WithCustomPagination
{
    use WithPagination;

    public function pageName(): string
    {
        if (property_exists($this, 'pageName')) {
            return $this->pageName;
        }

        return 'page';
    }
}
