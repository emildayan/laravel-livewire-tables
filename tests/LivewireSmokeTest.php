<?php

namespace Rappasoft\LaravelLivewireTables\Tests;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Livewire\Component;
use Livewire\Livewire;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Tests\Models\Pet;
use Rappasoft\LaravelLivewireTables\Traits\WithFilters;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;

class SmokeTable extends DataTableComponent
{
    use WithFilters; // the client's WhitelabelServicesTable uses the trait again on top of the base class

    protected string $pageName = 'domains';
    protected string $tableName = 'domains';
    public $showBulkActionsInHeader = false;
    public $bulkActionHeaderClass = 'smoke-bulk-header';
    public array $bulkActions = ['count' => 'Count'];
    public int $perPage = 2;
    public array $perPageAccepted = [2, 10, 25];
    public int $filterUpdates = 0;

    public function query(): Builder
    {
        return Pet::query()
            ->when($this->getFilter('species'), fn ($q, $v) => $q->where('species_id', $v))
            ->when($this->getFilter('born'), fn ($q, $v) => $q->where('last_visit', '>=', $v));
    }

    public function columns(): array
    {
        return [
            Column::make('Name', 'name')->sortable()->searchable(),
            Column::make('Age', 'age')->sortable(fn ($query, $direction) => $query->orderBy('age', $direction)),
        ];
    }

    public function filters(): array
    {
        return [
            'species' => Filter::make('Species')->select(['' => 'Any', 1 => 'Cat', 2 => 'Dog', 3 => 'Horse']),
            'born' => Filter::make('Born')->date(),
        ];
    }

    public function updatedFilters(): void
    {
        parent::updatedFilters();
        $this->filterUpdates++;
    }

    public function rowView(): string
    {
        return 'smoke::rows.pet';
    }

    public function setTableRowClass($row): string
    {
        return 'pet-row-'.$row->id;
    }

    public function setTableRowAttributes($row): array
    {
        return ['data-pet' => $row->id];
    }

    public function count(): int
    {
        return $this->selectedRowsQuery()->count();
    }
}

class SmokeHistoryTable extends SmokeTable
{
    protected string $pageName = 'history';
    protected string $tableName = 'history';
}

class SmokeOrderTable extends SmokeTable
{
}

class SmokePage extends Component
{
    public function render()
    {
        return '<div><livewire:smoke-table /><livewire:smoke-history-table /></div>';
    }
}

class LivewireSmokeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config()->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        config()->set('livewire-tables.theme', 'bootstrap-5');
        $this->app['view']->addNamespace('smoke', __DIR__.'/views');
        $this->app['view']->addLocation(__DIR__.'/views');
        Livewire::component('smoke-table', SmokeTable::class);
        Livewire::component('smoke-history-table', SmokeHistoryTable::class);
        Livewire::component('order.order-table', SmokeOrderTable::class);
    }

    public function test_every_package_view_compiles(): void
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__.'/../resources/views'));
        $n = 0;
        foreach ($files as $f) {
            if (! str_ends_with($f->getFilename(), '.blade.php')) {
                continue;
            }
            $tmp = tempnam(sys_get_temp_dir(), 'blade');
            file_put_contents($tmp, Blade::compileString(file_get_contents($f->getPathname())));
            exec(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($tmp).' 2>&1', $out, $rc);
            unlink($tmp);
            $this->assertSame(0, $rc, $f->getPathname().': '.implode("\n", $out));
            $n++;
        }
        $this->assertGreaterThan(60, $n);
    }

    /** Every theme renders with more than one page and survives the usual round trips. */
    public function test_every_theme_renders(): void
    {
        foreach (['bootstrap-5', 'bootstrap-4', 'tailwind'] as $theme) {
            config()->set('livewire-tables.theme', $theme);
            $t = Livewire::test(SmokeTable::class)
                ->assertSee('domains:Cartman')
                ->assertDontSee('domains:May')
                ->assertSeeHtml('wire:model.live="perPage"')
                ->assertSeeHtml('wire:model.live="selected"');
            $this->assertMatchesRegularExpression('/wire:model\.live(\.stop)?="filters\.species"/', $t->html());
            $t->call('nextPage', 'domains')->assertSee('domains:May')
                ->set('filters.search', 'Tu')->assertSee('Tux')->assertDontSee('Cartman')
                ->call('sortBy', 'age')
                ->set('selectPage', true)->assertDispatched('updatedSelected')
                ->call('resetAll');
        }
    }

    public function test_two_tables_on_one_page_keep_their_own_page(): void
    {
        Livewire::withQueryParams(['domains' => 2, 'history' => 3])->test(SmokePage::class)
            ->assertSeeHtmlInOrder(['domains:May', 'domains:Ben', 'history:Chico'])
            ->assertDontSee('domains:Cartman')
            ->assertDontSee('history:May')
            ->assertSeeHtml("gotoPage(1, 'domains')")
            ->assertSeeHtml("gotoPage(1, 'history')")
            ->assertDontSeeHtml("gotoPage(1, 'page')");

        $t = Livewire::withQueryParams([])->test(SmokeTable::class)
            ->assertSet('paginators', ['domains' => 1])
            ->call('gotoPage', 2, 'domains')
            ->assertSet('paginators.domains', 2)
            ->assertSee('domains:May')->assertDontSee('domains:Cartman')
            ->call('nextPage', 'domains')
            ->assertSee('domains:Chico')->assertDontSee('domains:May')
            ->call('previousPage', 'domains')
            ->assertSee('domains:Ben');
        $this->assertArrayNotHasKey('page', $t->get('paginators'));
        $this->assertSame('domains', $t->instance()->pageName());
    }

    public function test_filters_search_sort_and_deep_links(): void
    {
        // ?filters[...] deep link: the invalid date is dropped, the select applies
        $t = Livewire::withQueryParams(['filters' => ['born' => 'abc', 'species' => '1']])->test(SmokeTable::class)
            ->assertSee('domains:Cartman')->assertSee('domains:Tux')
            ->assertDontSee('May');
        $this->assertArrayNotHasKey('born', $t->get('filters'));
        $this->assertSame(1, $t->instance()->getFilter('species'));

        $t->set('filters.species', '3')->assertSee('domains:Ben')->assertDontSee('domains:Cartman')
            ->set('filters.species', '99')->assertSet('filters.species', null)->assertSee('domains:Cartman')
            ->set('filters.born', '2026-02-31')->assertSet('filters.born', null)
            ->set('filters.born', '2020-01-01')->assertSet('filters.born', '2020-01-01')
            ->assertSet('filterUpdates', 4)->assertSee('No items found')
            ->set('filters.born', null)
            ->set('filters.search', 'Chi')->assertSee('domains:Chico')->assertDontSee('domains:Ben')
            ->call('resetFilters')
            ->assertSet('filters.species', null)->assertSet('filters.born', null)->assertSet('filters.search', 'Chi')
            ->set('filters.search', '')->assertSet('filters.search', null)
            ->call('sortBy', 'age')->assertSet('sorts', ['age' => 'asc'])
            ->assertSeeHtmlInOrder(['domains:May', 'domains:Cartman'])->assertDontSee('domains:Tux') // age is a string column
            ->call('sortBy', 'age')->assertSeeHtmlInOrder(['domains:Tux', 'domains:Chico'])
            ->call('sortBy', 'age')->assertSet('sorts', [])
            ->assertSeeHtml('pet-row-1')->assertSeeHtml('data-pet="1"');

        // LW2 search modifiers keep their LW2 behaviour
        $t->assertSeeHtml('wire:model.live="filters.search"')
            ->set('searchFilterDebounce', 500)->assertSeeHtml('wire:model.live.debounce.500ms="filters.search"')
            ->set('searchFilterDebounce', null)->set('searchFilterDefer', true)->assertSeeHtml('wire:model.defer="filters.search"')
            ->set('searchFilterDefer', null)->set('searchFilterLazy', true)->assertSeeHtml('wire:model.lazy="filters.search"');
    }

    public function test_selection_per_page_and_events(): void
    {
        $t = Livewire::test(SmokeTable::class)
            ->assertDontSeeHtml('wire:model.live="selectPage"')
            ->set('showBulkActionsInHeader', true)
            ->assertSeeHtml('wire:model.live="selectPage"')->assertSeeHtml('smoke-bulk-header')
            ->assertSeeHtml('wire:click.prevent="count"')
            ->set('hideBulkActionsDropdown', true)->assertDontSeeHtml('wire:click.prevent="count"')
            ->set('selectPage', true)->assertDispatched('updatedSelected')
            ->assertSet('selected', ['1', '2']);
        $this->assertSame(2, $t->instance()->count());

        $t->set('selected', ['3'])->assertDispatched('updatedSelected')->assertSet('selectPage', false);
        $this->assertSame([3], array_map('intval', $t->instance()->selectedKeys()));

        $t->call('selectAll')->assertSet('selectAll', true);
        $this->assertSame(5, $t->instance()->count());

        $t->set('selectPage', false)->assertDispatched('updatedSelected')->assertSet('selected', [])->assertSet('selectAll', false)
            ->call('gotoPage', 3, 'domains')
            ->set('perPage', 10)->assertSet('perPage', 10)->assertSee('domains:Chico')->assertSee('domains:Cartman');
        $this->assertSame(10, session('domains-perPage'));
        $this->assertSame(10, Livewire::test(SmokeTable::class)->get('perPage'));
        $this->assertSame(2, Livewire::test(SmokeHistoryTable::class)->get('perPage'));

        $t->set('perPage', 7)->assertSet('perPage', 2)
            ->dispatch('refreshDatatable')->assertSee('domains:Cartman');
    }

    public function test_order_item_hack(): void
    {
        if (! class_exists('App\Models\Invoice')) {
            class_alias(Pet::class, 'App\Models\Invoice');
        }

        Livewire::test('order.order-table')
            ->assertSee('order-item 1')
            ->call('sortBy', 'name')->assertSee('order-item 4')
            ->call('nextPage', 'domains')->assertSee('order-item 3');

        Livewire::test('smoke-table')->assertSee('domains:Cartman')->assertDontSee('order-item');
    }

    public function test_make_command_runs(): void
    {
        $this->artisan('make:datatable', ['name' => 'SmokeMadeTable', '--force' => true])->assertExitCode(0);
        $made = File::glob(app_path('{Livewire,Http/Livewire}/SmokeMadeTable.php'), GLOB_BRACE);
        $this->assertCount(1, $made);
        $this->assertStringContainsString('class SmokeMadeTable extends DataTableComponent', file_get_contents($made[0]));
        File::delete($made);
    }
}
