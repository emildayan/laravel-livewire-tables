<?php

namespace Rappasoft\LaravelLivewireTables\Traits;

use Livewire\WithPagination;

/**
 * Trait WithCustomPagination.
 */
trait WithCustomPagination
{
    use WithPagination;

    /**
     * Livewire 2 kept this in WithPagination; the tailwind pagination view still counts in it.
     */
    protected $numberOfPaginatorsRendered = [];

    public function pageName(): string
    {
        if (property_exists($this, 'pageName')) {
            return $this->pageName;
        }

        return 'page';
    }
}
