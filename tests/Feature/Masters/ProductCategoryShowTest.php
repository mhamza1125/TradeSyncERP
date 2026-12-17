<?php

namespace Tests\Feature\Masters;

use App\Models\ProductCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsInspections;
use Tests\TestCase;

/**
 * The category View page loaded a testing-parameters relation whose tables were dropped
 * (2026_06_06_082351_drop_testing_parameter_tables), so it returned 500.
 */
class ProductCategoryShowTest extends TestCase
{
    use BuildsInspections, RefreshDatabase;

    public function test_category_show_page_renders(): void
    {
        $this->actingAs($this->userWithRole('Admin'));
        $category = ProductCategory::create(['category_name' => 'Footwear <b>X</b>', 'status' => true]);

        $this->get(route('masters.categories.show', $category))
            ->assertOk()
            ->assertSee('Footwear &lt;b&gt;X&lt;/b&gt;', false)
            ->assertDontSee('Testing Parameters');
    }
}
