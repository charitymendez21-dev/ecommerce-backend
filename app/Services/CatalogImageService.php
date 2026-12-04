<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductImage;
use App\Support\PublicImageUrl;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class CatalogImageService
{
    public function storeCategoryImage(UploadedFile $image): string
    {
        return $this->store($image, 'categories');
    }

    /**
     * @param  list<UploadedFile>  $images
     * @param  list<int>  $sortOrders
     * @return list<ProductImage>
     */
    public function storeProductImages(
        Product $product,
        array $images,
        array $sortOrders,
        ?int $primaryIndex,
    ): array {
        $storedPaths = [];
        $createdImages = [];
        $hasPrimary = $product->images()->where('is_primary', true)->exists();

        try {
            if ($primaryIndex !== null || ! $hasPrimary) {
                $product->images()->update(['is_primary' => false]);
            }

            foreach ($images as $index => $image) {
                $path = $this->store($image, 'products');
                $storedPaths[] = $path;

                $createdImages[] = $product->images()->create([
                    'image_path' => $path,
                    'is_primary' => $primaryIndex === $index || (! $hasPrimary && $index === 0),
                    'sort_order' => $sortOrders[$index] ?? ((int) $product->images()->max('sort_order') + 1),
                ]);
            }
        } catch (\Throwable $exception) {
            foreach ($storedPaths as $path) {
                Storage::disk('public')->delete($path);
            }

            throw $exception;
        }

        return $createdImages;
    }

    public function setPrimaryImage(ProductImage $image): void
    {
        $image->product->images()->update(['is_primary' => false]);
        $image->update(['is_primary' => true]);
    }

    public function deleteProductImage(ProductImage $image): void
    {
        $product = $image->product;
        $wasPrimary = $image->is_primary;

        $this->delete($image->image_path);
        $image->delete();

        if ($wasPrimary) {
            $nextImage = $product->images()->orderBy('sort_order')->first();
            $nextImage?->update(['is_primary' => true]);
        }
    }

    public function delete(string $path): void
    {
        if (PublicImageUrl::isExternal($path) || PublicImageUrl::isPublicAsset($path)) {
            return;
        }

        $disk = Storage::disk('public');
        if ($disk->exists($path) && ! $disk->delete($path)) {
            throw new RuntimeException("Unable to delete catalog image [{$path}].");
        }
    }

    private function store(UploadedFile $image, string $directory): string
    {
        $path = $image->storePublicly($directory, 'public');

        if (! is_string($path) || $path === '') {
            throw new RuntimeException('Unable to store catalog image.');
        }

        return $path;
    }
}
