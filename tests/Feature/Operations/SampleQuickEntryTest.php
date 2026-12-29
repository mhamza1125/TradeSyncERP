<?php

namespace Tests\Feature\Operations;

use App\Models\Sample;
use App\Models\SampleColor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsInspections;
use Tests\TestCase;

/** A sample can be booked in with nothing typed; the gaps fill themselves in. */
class SampleQuickEntryTest extends TestCase
{
    use BuildsInspections, RefreshDatabase;

    public function test_an_empty_form_still_books_a_sample(): void
    {
        $this->actingAs($this->userWithRole('Admin'));

        $this->post(route('samples.store'), [])->assertSessionHasNoErrors();

        $sample = Sample::latest('id')->first();
        $this->assertSame('Unnamed sample', $sample->product_name);
        $this->assertSame(now()->toDateString(), $sample->receive_date->toDateString());
        $this->assertNull($sample->customer_id);
        $this->assertNull($sample->category_id);
    }

    public function test_the_article_names_the_sample_and_a_colour_without_quantity_counts_as_one(): void
    {
        $this->actingAs($this->userWithRole('Admin'));
        $color = SampleColor::create(['name' => 'Black']);

        $this->post(route('samples.store'), ['article' => 'SD-W2', 'variations' => [['color_id' => $color->id, 'quantity' => '']]])
            ->assertSessionHasNoErrors();

        $sample = Sample::latest('id')->first();
        $this->assertSame('SD-W2', $sample->product_name);
        $this->assertSame(1, (int) $sample->variations()->value('quantity'));
        $this->get(route('samples.index'))->assertOk();
        $this->get(route('samples.show', $sample))->assertOk();
    }
}
