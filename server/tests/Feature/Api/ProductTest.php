<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSeeder::class);
    }

    public function test_store_lists_products_and_categories(): void
    {
        $this->getJson('/api/products')->assertOk()->assertJsonCount(10, 'data');
        $this->getJson('/api/categories')->assertOk()->assertJsonCount(3, 'data');
    }

    public function test_store_filters_by_category_and_price(): void
    {
        $goatCategoryId = Category::where('name', 'نيفة')->value('id');
        $this->getJson("/api/products?category_id={$goatCategoryId}")->assertJsonCount(3, 'data');
        $this->getJson('/api/products?min_price=10000&max_price=15000')->assertJsonCount(2, 'data');
        $this->getJson('/api/products?category_id=999')->assertJsonValidationErrors('category_id');
    }
    
    public function test_max_price_must_not_be_below_min_price(): void
        {
            $this->getJson('/api/products?min_price=15000&max_price=10000')
                ->assertUnprocessable()
                ->assertJsonValidationErrors('max_price');

            // equal is allowed: only "خروف بلدي" costs exactly 17800
            $this->getJson('/api/products?min_price=17800&max_price=17800')
                ->assertOk()
                ->assertJsonCount(1, 'data');

            // max alone still works (no min to compare with): 9800 + 6500
            $this->getJson('/api/products?max_price=10000')
                ->assertOk()
                ->assertJsonCount(2, 'data');
        }

    public function test_max_price_zero_is_a_real_filter(): void
        {
            // before the fix, 0 was ignored and all 10 products came back
            $this->getJson('/api/products?max_price=0')
                ->assertOk()
                ->assertJsonCount(0, 'data');
        }

    public function test_product_seeder_can_run_twice(): void
    {
        $this->seed(ProductSeeder::class);

        $this->getJson('/api/products')->assertJsonCount(10, 'data');
    }
}
