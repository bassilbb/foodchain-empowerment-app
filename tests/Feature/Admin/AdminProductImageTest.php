<?php

namespace Tests\Feature\Admin;

use App\Models\AdminUser;
use App\Models\Marketplace\Category;
use App\Models\Marketplace\Product;
use App\Models\Marketplace\ProductImage;
use App\Models\Marketplace\Vendor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminProductImageTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $admin;

    private Vendor $vendor;

    private Category $category;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->admin = AdminUser::create([
            'name' => 'Image Admin',
            'email' => 'image-admin@example.com',
            'password' => bcrypt('password'),
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $vendorUser = User::factory()->create([
            'is_active' => true,
            'membership_expires_at' => now()->addYear(),
        ]);

        $this->vendor = Vendor::create([
            'user_id' => $vendorUser->id,
            'name' => 'Image Store',
            'slug' => 'image-store-'.uniqid(),
            'business_name' => 'Image Business',
            'status' => 'approved',
            'commission_rate' => 10,
        ]);

        $this->category = Category::create([
            'name' => 'Groceries',
            'slug' => 'groceries-'.uniqid(),
            'is_active' => true,
        ]);

        $this->product = Product::create([
            'vendor_id' => $this->vendor->id,
            'category_id' => $this->category->id,
            'name' => 'Photo Product',
            'slug' => 'photo-product-'.uniqid(),
            'sku' => Product::generateSku(),
            'unit' => 'kg',
            'price' => 4500,
            'stock_quantity' => 100,
            'is_active' => true,
            'approval_status' => 'approved',
        ]);
    }

    private function makeImage(string $name, bool $primary): ProductImage
    {
        $path = 'marketplace/products/'.$this->product->id.'/'.$name;
        Storage::disk('public')->put($path, 'image-bytes');

        return ProductImage::create([
            'product_id' => $this->product->id,
            'image_path' => $path,
            'is_primary' => $primary,
            'is_placeholder' => false,
            'sort_order' => ProductImage::where('product_id', $this->product->id)->count(),
        ]);
    }

    private function actingAsAdmin()
    {
        return $this->actingAs($this->admin, 'admin');
    }

    public function test_admin_can_delete_a_product_image(): void
    {
        $image = $this->makeImage('delete-me.jpg', false);

        $this->actingAsAdmin()
            ->delete(route('admin.marketplace.products.images.destroy', [$this->product, $image]))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('marketplace_product_images', ['id' => $image->id]);
        Storage::disk('public')->assertMissing($image->image_path);
    }

    public function test_deleting_the_primary_image_promotes_another(): void
    {
        $primary = $this->makeImage('primary.jpg', true);
        $fallback = $this->makeImage('fallback.jpg', false);

        $this->actingAsAdmin()
            ->delete(route('admin.marketplace.products.images.destroy', [$this->product, $primary]))
            ->assertRedirect();

        $this->assertDatabaseMissing('marketplace_product_images', ['id' => $primary->id]);
        $this->assertTrue($fallback->fresh()->is_primary);
    }

    public function test_admin_can_make_an_image_primary(): void
    {
        $oldPrimary = $this->makeImage('old-primary.jpg', true);
        $newPrimary = $this->makeImage('new-primary.jpg', false);

        $this->actingAsAdmin()
            ->post(route('admin.marketplace.products.images.primary', [$this->product, $newPrimary]))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertTrue($newPrimary->fresh()->is_primary);
        $this->assertFalse($oldPrimary->fresh()->is_primary);
    }

    public function test_uploaded_image_can_be_set_as_primary_in_the_same_request(): void
    {
        $oldPrimary = $this->makeImage('existing-primary.jpg', true);

        $this->actingAsAdmin()
            ->put(route('admin.marketplace.products.update', $this->product), [
                'name' => $this->product->name,
                'category_id' => $this->category->id,
                'vendor_id' => $this->vendor->id,
                'unit' => 'kg',
                'price' => 4500,
                'stock_quantity' => 100,
                'is_active' => 1,
                'make_primary' => 1,
                'images' => [UploadedFile::fake()->image('brand-new.jpg', 600, 600)],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $newImage = ProductImage::where('product_id', $this->product->id)
            ->where('is_placeholder', false)
            ->where('id', '!=', $oldPrimary->id)
            ->firstOrFail();

        $this->assertTrue($newImage->is_primary);
        $this->assertFalse($oldPrimary->fresh()->is_primary);
        Storage::disk('public')->assertExists($newImage->image_path);
    }

    public function test_admin_cannot_delete_an_image_from_another_product(): void
    {
        $otherProduct = Product::create([
            'vendor_id' => $this->vendor->id,
            'category_id' => $this->category->id,
            'name' => 'Other Product',
            'slug' => 'other-product-'.uniqid(),
            'sku' => Product::generateSku(),
            'unit' => 'kg',
            'price' => 1000,
            'stock_quantity' => 10,
            'is_active' => true,
            'approval_status' => 'approved',
        ]);

        $foreignImage = ProductImage::create([
            'product_id' => $otherProduct->id,
            'image_path' => 'marketplace/products/'.$otherProduct->id.'/foreign.jpg',
            'is_primary' => true,
            'is_placeholder' => false,
            'sort_order' => 0,
        ]);

        $this->actingAsAdmin()
            ->delete(route('admin.marketplace.products.images.destroy', [$this->product, $foreignImage]))
            ->assertNotFound();

        $this->assertDatabaseHas('marketplace_product_images', ['id' => $foreignImage->id]);
    }
}
