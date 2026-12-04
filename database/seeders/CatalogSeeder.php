<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use App\Notifications\NewOrderNotification;
use App\Notifications\OrderPlacedNotification;
use App\Services\ReviewService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CatalogSeeder extends Seeder
{
    private const DEPRECATED_CHARGER_PHOTO_URL = 'https://images.unsplash.com/photo-1609592424747-266f1f0b052f?fit=crop&w=640&q=80&fm=jpg';

    private const PRODUCT_PHOTO_URLS = [
        '14-inch-business-laptop' => 'https://images.unsplash.com/photo-1496181133206-80ce9b88a853?fit=crop&w=640&q=80&fm=jpg',
        '5g-smartphone-256gb' => 'https://images.unsplash.com/photo-1511707171634-5f897ff02aa9?fit=crop&w=640&q=80&fm=jpg',
        'noise-cancelling-headphones' => 'https://images.unsplash.com/photo-1505740420928-5e560c06d30e?fit=crop&w=640&q=80&fm=jpg',
        'mechanical-keyboard' => 'https://images.unsplash.com/photo-1587829741301-dc798b83add3?fit=crop&w=640&q=80&fm=jpg',
        '2tb-portable-ssd' => 'https://images.unsplash.com/photo-1756836857570-127b0408b676?fit=crop&w=640&q=80&fm=jpg',
        'wi-fi-6e-router' => 'https://images.unsplash.com/photo-1544197150-b99a580bb7a8?fit=crop&w=640&q=80&fm=jpg',
        'smart-led-starter-kit' => 'https://images.unsplash.com/photo-1558002038-1055907df827?fit=crop&w=640&q=80&fm=jpg',
        'wireless-game-controller' => 'https://images.unsplash.com/photo-1612287230202-1ff1d85d1bdf?fit=crop&w=640&q=80&fm=jpg',
        '27-inch-qhd-monitor' => 'https://images.unsplash.com/photo-1527443224154-c4a3942d3acf?fit=crop&w=640&q=80&fm=jpg',
        '11-inch-android-tablet' => 'https://images.unsplash.com/photo-1544244015-0df4b3ffc6b0?fit=crop&w=640&q=80&fm=jpg',
        'portable-bluetooth-speaker' => 'https://images.unsplash.com/photo-1608043152269-423dbba4e7e1?fit=crop&w=640&q=80&fm=jpg',
        'usb-c-docking-station' => 'https://images.unsplash.com/photo-1625842268584-8f3296236761?fit=crop&w=640&q=80&fm=jpg',
        '1tb-nvme-ssd' => 'https://images.unsplash.com/photo-1597872200969-2b65d4619d8a?fit=crop&w=640&q=80&fm=jpg',
        'mesh-wi-fi-6-node' => 'https://images.unsplash.com/photo-1544197150-b99a580bb7a8?fit=crop&w=640&q=80&fm=jpg',
        'indoor-wi-fi-security-camera' => 'https://images.unsplash.com/photo-1558002038-1055907df827?fit=crop&w=640&q=80&fm=jpg',
        'usb-c-gaming-headset' => 'https://images.unsplash.com/photo-1505740420928-5e560c06d30e?fit=crop&w=640&q=80&fm=jpg',
        'mini-desktop-pc' => 'https://images.unsplash.com/photo-1593642632823-8f785ba67e45?fit=crop&w=640&q=80&fm=jpg',
        'tablet-stylus-pen' => 'https://images.unsplash.com/photo-1544244015-0df4b3ffc6b0?fit=crop&w=640&q=80&fm=jpg',
        'usb-condenser-microphone' => 'https://images.unsplash.com/photo-1590602847861-f357a9332bbc?fit=crop&w=640&q=80&fm=jpg',
        '65w-gan-usb-c-charger' => '/images/products/65w-gan-usb-c-charger.svg',
        '32gb-ddr5-memory-kit' => 'https://images.unsplash.com/photo-1562976540-1502c2145186?fit=crop&w=640&q=80&fm=jpg',
        '1080p-usb-webcam' => 'https://images.unsplash.com/photo-1587826080692-f439cd0b70da?fit=crop&w=640&q=80&fm=jpg',
        'smart-plug-4-pack' => 'https://images.unsplash.com/photo-1558002038-1055907df827?fit=crop&w=640&q=80&fm=jpg',
        'wireless-gaming-mouse' => 'https://images.unsplash.com/photo-1527814050087-3793815479db?fit=crop&w=640&q=80&fm=jpg',
        '16-inch-creator-laptop' => 'https://images.unsplash.com/photo-1517336714731-489689fd1ca8?fit=crop&w=640&q=80&fm=jpg',
        'gps-smartwatch' => 'https://images.unsplash.com/photo-1523275335684-37898b6baf30?fit=crop&w=640&q=80&fm=jpg',
        'wireless-earbuds' => 'https://images.unsplash.com/photo-1606220945770-b5b6c2c55bf1?fit=crop&w=640&q=80&fm=jpg',
        '8-port-usb-c-hub' => 'https://images.unsplash.com/photo-1625842268584-8f3296236761?fit=crop&w=640&q=80&fm=jpg',
        '128gb-usb-flash-drive' => 'https://images.unsplash.com/photo-1618410320928-25228d811631?fit=crop&w=640&q=80&fm=jpg',
        'rechargeable-game-controller' => 'https://images.unsplash.com/photo-1612287230202-1ff1d85d1bdf?fit=crop&w=640&q=80&fm=jpg',
        '4k-mirrorless-camera' => 'https://images.unsplash.com/photo-1516035069371-29a1b244cc32?fit=crop&w=640&q=80&fm=jpg',
        'portable-photo-printer' => 'https://images.unsplash.com/photo-1612815154858-60aa4c59eaa6?fit=crop&w=640&q=80&fm=jpg',
        'laser-all-in-one-printer' => 'https://images.unsplash.com/photo-1612815154858-60aa4c59eaa6?fit=crop&w=640&q=80&fm=jpg',
        '4k-streaming-webcam' => 'https://images.unsplash.com/photo-1587826080692-f439cd0b70da?fit=crop&w=640&q=80&fm=jpg',
        '2-bay-nas-enclosure' => 'https://images.unsplash.com/photo-1597872200969-2b65d4619d8a?fit=crop&w=640&q=80&fm=jpg',
        'wi-fi-7-mesh-router' => 'https://images.unsplash.com/photo-1544197150-b99a580bb7a8?fit=crop&w=640&q=80&fm=jpg',
        '32-inch-4k-gaming-monitor' => 'https://images.unsplash.com/photo-1527443224154-c4a3942d3acf?fit=crop&w=640&q=80&fm=jpg',
        'smart-video-doorbell' => 'https://images.unsplash.com/photo-1558002038-1055907df827?fit=crop&w=640&q=80&fm=jpg',
        '100w-gan-usb-c-charger' => 'https://images.unsplash.com/photo-1609592424747-266f1f0b052f?fit=crop&w=640&q=80&fm=jpg',
        '1tb-microsd-card' => 'https://images.unsplash.com/photo-1756836857570-127b0408b676?fit=crop&w=640&q=80&fm=jpg',
        'wireless-keyboard-and-mouse-combo' => 'https://images.unsplash.com/photo-1587829741301-dc798b83add3?fit=crop&w=640&q=80&fm=jpg',
        '65-inch-4k-smart-tv' => 'https://images.unsplash.com/photo-1593359677879-a4bb92f829d1?fit=crop&w=640&q=80&fm=jpg',
    ];

    public function run(): void
    {
        $categorySpecs = [
            ['Laptops & Desktops', 'Portable computers, desktop PCs, and workstation essentials.'],
            ['Phones & Tablets', 'Smartphones, tablets, and mobile productivity accessories.'],
            ['Audio', 'Headphones, speakers, microphones, and everyday audio gear.'],
            ['Computer Accessories', 'Keyboards, mice, docks, webcams, and desk setup upgrades.'],
            ['Storage & Memory', 'Solid-state drives, memory kits, and portable data storage.'],
            ['Networking', 'Routers and mesh networking equipment for connected homes and offices.'],
            ['Smart Home', 'Connected lighting, security, and home automation devices.'],
            ['Gaming', 'Displays, controllers, headsets, and accessories for gaming setups.'],
            ['Cameras & Photography', 'Digital cameras, lenses, and photography equipment.'],
            ['Printers & Scanners', 'Home and office printers, scanners, and printing supplies.'],
            ['Displays & Monitors', 'Computer monitors and large-screen displays.'],
        ];
        $legacyCategorySlugs = [
            'electronics', 'home-kitchen', 'clothing', 'beauty',
            'sports-outdoors', 'books', 'toys-games', 'accessories',
        ];
        $legacyCategories = Category::withTrashed()
            ->whereIn('slug', $legacyCategorySlugs)
            ->get()
            ->keyBy('slug');

        $categories = collect($categorySpecs)->values()->mapWithKeys(function (array $spec, int $index) use ($legacyCategories, $legacyCategorySlugs): array {
            [$name, $description] = $spec;
            $slug = Str::slug($name);
            $legacySlug = $legacyCategorySlugs[$index] ?? null;
            $category = Category::withTrashed()->where('slug', $slug)->first()
                ?? ($legacySlug ? $legacyCategories->get($legacySlug) : null)
                ?? new Category;
            $category->fill(['name' => $name, 'description' => $description, 'status' => 'active']);
            $category->slug = $slug;
            $category->save();
            if ($category->trashed()) {
                $category->restore();
            }

            return [$slug => $category];
        });

        $brandNames = ['Corebyte', 'PixelPeak', 'SoundForge', 'Nexalink', 'VoltEdge', 'HomeSync'];
        $legacyBrandSlugs = ['northstar', 'everwell', 'brightline', 'fieldwork', 'oak-ivy', 'daybreak'];
        $legacyBrands = Brand::query()->whereIn('slug', $legacyBrandSlugs)->get()->keyBy('slug');
        $brands = collect($brandNames)->values()->mapWithKeys(function (string $name, int $index) use ($legacyBrands, $legacyBrandSlugs): array {
            $slug = Str::slug($name);
            $brand = Brand::query()->where('slug', $slug)->first()
                ?? ($legacyBrands->get($legacyBrandSlugs[$index]) ?? new Brand);
            $brand->fill(['name' => $name, 'slug' => $slug])->save();

            return [$brand->slug => $brand];
        });

        $productSpecs = [
            ['14-inch Business Laptop', 899.99, 'A lightweight laptop for everyday work, study, and video calls.', 'laptops-desktops'],
            ['5G Smartphone 256GB', 749.99, 'A modern 5G smartphone with ample storage for apps, photos, and media.', 'phones-tablets'],
            ['Noise-Cancelling Headphones', 179.99, 'Over-ear wireless headphones with active noise cancellation and a built-in microphone.', 'audio'],
            ['Mechanical Keyboard', 89.99, 'A responsive mechanical keyboard designed for long work sessions and gaming.', 'computer-accessories'],
            ['2TB Portable SSD', 149.99, 'Fast portable solid-state storage for project files, backups, and media libraries.', 'storage-memory'],
            ['Wi-Fi 6E Router', 169.99, 'A tri-band router built for stable, high-speed home and small-office connectivity.', 'networking'],
            ['Smart LED Starter Kit', 49.99, 'Connected LED bulbs with app-based dimming and scheduling controls.', 'smart-home'],
            ['Wireless Game Controller', 69.99, 'A low-latency wireless controller with ergonomic grips and rechargeable power.', 'gaming'],
            ['27-inch QHD Monitor', 329.99, 'A sharp QHD monitor suited to multitasking, creative work, and entertainment.', 'displays-monitors'],
            ['11-inch Android Tablet', 399.99, 'A portable tablet for reading, streaming, note-taking, and everyday productivity.', 'phones-tablets'],
            ['Portable Bluetooth Speaker', 79.99, 'A compact Bluetooth speaker with clear sound for desk and travel use.', 'audio'],
            ['USB-C Docking Station', 129.99, 'A multiport dock that expands a compatible laptop with display, data, and power connections.', 'computer-accessories'],
            ['1TB NVMe SSD', 89.99, 'An internal NVMe solid-state drive for faster application launches and file transfers.', 'storage-memory'],
            ['Mesh Wi-Fi 6 Node', 119.99, 'An expandable mesh node that helps extend wireless coverage through a home or office.', 'networking'],
            ['Indoor Wi-Fi Security Camera', 99.99, 'A connected indoor camera with motion alerts and live viewing from a companion app.', 'smart-home'],
            ['USB-C Gaming Headset', 99.99, 'A comfortable wired headset with a clear boom microphone for gaming and calls.', 'gaming'],
            ['Mini Desktop PC', 499.99, 'A compact desktop computer for office applications, media, and everyday multitasking.', 'laptops-desktops'],
            ['Tablet Stylus Pen', 69.99, 'A rechargeable stylus for precise notes, sketches, and tablet navigation.', 'phones-tablets'],
            ['USB Condenser Microphone', 119.99, 'A plug-and-play microphone for streaming, podcasting, and remote meetings.', 'audio'],
            ['65W GaN USB-C Charger', 39.99, 'A compact 65W charger for compatible laptops, tablets, and phones.', 'computer-accessories'],
            ['32GB DDR5 Memory Kit', 99.99, 'A matched DDR5 memory kit for compatible desktop systems.', 'storage-memory'],
            ['1080p USB Webcam', 59.99, 'A full-HD webcam with automatic light adjustment for video calls and streaming.', 'computer-accessories'],
            ['Smart Plug 4-Pack', 29.99, 'Four app-controlled smart plugs for scheduling compatible household devices.', 'smart-home'],
            ['Wireless Gaming Mouse', 59.99, 'A programmable wireless mouse with adjustable sensitivity and a rechargeable battery.', 'computer-accessories'],
            ['16-inch Creator Laptop', 1299.99, 'A high-performance laptop for demanding creative applications and multitasking.', 'laptops-desktops'],
            ['GPS Smartwatch', 199.99, 'A connected smartwatch with GPS, activity tracking, and smartphone notifications.', 'phones-tablets'],
            ['Wireless Earbuds', 99.99, 'Compact wireless earbuds with a charging case for calls, music, and commuting.', 'audio'],
            ['8-Port USB-C Hub', 49.99, 'A portable hub that adds commonly used USB, display, and card-reader connections.', 'computer-accessories'],
            ['128GB USB Flash Drive', 19.99, 'A pocket-sized USB drive for moving documents, photos, and project files.', 'storage-memory'],
            ['Rechargeable Game Controller', 69.99, 'A rechargeable controller with precise controls for compatible gaming systems.', 'gaming'],
            ['4K Mirrorless Camera', 1099.99, 'A mirrorless camera with 4K video capture and interchangeable-lens support.', 'cameras-photography'],
            ['Portable Photo Printer', 149.99, 'A compact photo printer for producing color snapshots from a phone or camera.', 'printers-scanners'],
            ['Laser All-in-One Printer', 249.99, 'A monochrome laser printer with scanning and copying for a small office.', 'printers-scanners'],
            ['4K Streaming Webcam', 129.99, 'A high-resolution webcam with autofocus for streaming and professional video calls.', 'computer-accessories'],
            ['2-Bay NAS Enclosure', 229.99, 'A network-attached storage enclosure for shared files and local backups.', 'storage-memory'],
            ['Wi-Fi 7 Mesh Router', 279.99, 'A next-generation mesh router system for high-speed whole-home wireless coverage.', 'networking'],
            ['32-inch 4K Gaming Monitor', 499.99, 'A 4K gaming monitor with a high refresh rate and adaptive sync support.', 'displays-monitors'],
            ['Smart Video Doorbell', 159.99, 'A connected doorbell camera with motion alerts and two-way audio.', 'smart-home'],
            ['100W GaN USB-C Charger', 79.99, 'A compact 100W multiport charger for compatible laptops and mobile devices.', 'computer-accessories'],
            ['1TB microSD Card', 119.99, 'A high-capacity microSD card for compatible cameras, phones, and handheld devices.', 'storage-memory'],
            ['Wireless Keyboard and Mouse Combo', 69.99, 'A matched wireless keyboard and mouse set for a tidy desktop workspace.', 'computer-accessories'],
            ['65-inch 4K Smart TV', 899.99, 'A 4K smart television with streaming apps and HDR picture support.', 'displays-monitors'],
        ];
        $brandModels = $brands->values();
        $catalogProducts = collect();

        foreach ($productSpecs as $index => [$name, $price, $description, $categorySlug]) {
            $slug = Str::slug($name);
            $category = $categories[$categorySlug];
            $brand = $brandModels[$index % $brandModels->count()];
            $product = Product::withTrashed()->updateOrCreate(
                ['sku' => sprintf('DEMO-%04d', $index + 1)],
                [
                    'name' => $name,
                    'slug' => $slug,
                    'category_id' => $category->id,
                    'brand_id' => $brand->id,
                    'description' => $description,
                    'price' => $price,
                    'sale_price' => $index % 4 === 0 ? round($price * 0.9, 2) : null,
                    'stock_quantity' => match ($index) {
                        7 => 0,
                        8 => 2,
                        default => 8 + ($index % 30),
                    },
                    'low_stock_threshold' => 5,
                    'is_featured' => $index < 6,
                    'status' => 'active',
                ],
            );
            if ($product->trashed()) {
                $product->restore();
            }

            $imagePath = self::PRODUCT_PHOTO_URLS[$slug]
                ?? throw new \RuntimeException("Missing catalog image for product [{$slug}].");

            $primaryImage = $product->images()->where('is_primary', true)->first();
            if (
                ! $primaryImage
                || $primaryImage->image_path === 'products/placeholder.svg'
                || Str::startsWith($primaryImage->image_path, 'products/catalog/')
                || in_array($primaryImage->image_path, self::PRODUCT_PHOTO_URLS, true)
                || $primaryImage->image_path === self::DEPRECATED_CHARGER_PHOTO_URL
            ) {
                $image = $primaryImage
                    ?? $product->images()->where('image_path', 'products/placeholder.svg')->first()
                    ?? $product->images()->where('image_path', 'like', 'products/catalog/%')->first();
                if ($image) {
                    $image->update([
                        'image_path' => $imagePath,
                        'is_primary' => true,
                        'sort_order' => 0,
                    ]);
                    $product->images()->where('id', '!=', $image->id)->update(['is_primary' => false]);
                } else {
                    $product->images()->create([
                        'image_path' => $imagePath,
                        'is_primary' => true,
                        'sort_order' => 0,
                    ]);
                }
            }

            $catalogProducts->push($product);
        }

        $reviewers = collect([
            'Alex Morgan',
            'Sam Taylor',
            'Jordan Lee',
        ])->values()->map(function (string $name, int $index): User {
            $reviewer = User::withTrashed()->updateOrCreate(
                ['email' => 'catalog-reviewer'.($index + 1).'@example.test'],
                [
                    'name' => $name,
                    'password' => Hash::make('Customer@123'),
                ],
            );
            $reviewer->forceFill([
                'role' => 'customer',
                'is_active' => true,
            ])->save();
            if ($reviewer->trashed()) {
                $reviewer->restore();
            }

            return $reviewer;
        });

        $demoReviews = [
            [0, 0, 5],
            [1, 0, 4],
            [2, 0, 5],
            [0, 1, 3],
            [4, 1, 4],
            [5, 1, 5],
        ];
        $reviewService = app(ReviewService::class);
        foreach ($demoReviews as [$productIndex, $reviewerIndex, $rating]) {
            $product = $catalogProducts[$productIndex];
            $reviewer = $reviewers[$reviewerIndex];
            Review::updateOrCreate(
                ['product_id' => $product->id, 'user_id' => $reviewer->id],
                [
                    'rating' => $rating,
                    'comment' => $product->name.' was easy to set up and works reliably in my everyday tech setup.',
                ],
            );
            $reviewService->recalculateProductRating($product);
        }

        $orderSpecs = [
            ['DEMO-ORDER-0001', 0, 'delivered', [0 => 4, 1 => 2, 2 => 1], ['pending', 'processing', 'shipped', 'delivered'], 185],
            ['DEMO-ORDER-0002', 1, 'delivered', [0 => 3, 4 => 5, 5 => 2], ['pending', 'processing', 'shipped', 'delivered'], 150],
            ['DEMO-ORDER-0003', 2, 'cancelled', [0 => 2], ['pending', 'cancelled'], 100],
            ['DEMO-ORDER-0004', 0, 'pending', [3 => 1, 6 => 2], ['pending'], 60],
            ['DEMO-ORDER-0005', 1, 'processing', [2 => 1, 7 => 1], ['pending', 'processing'], 30],
            ['DEMO-ORDER-0006', 2, 'shipped', [8 => 1, 9 => 1], ['pending', 'processing', 'shipped'], 0],
        ];
        $admin = User::query()->where('role', 'admin')->first();

        foreach ($orderSpecs as [$orderNumber, $reviewerIndex, $status, $items, $historyStatuses, $ageInDays]) {
            $reviewer = $reviewers[$reviewerIndex];
            $order = Order::updateOrCreate(
                ['order_number' => $orderNumber],
                [
                    'user_id' => $reviewer->id,
                    'status' => $status,
                    'payment_status' => $status === 'delivered' ? 'paid' : 'unpaid',
                    'payment_method' => 'cod',
                    'shipping_name' => $reviewer->name,
                    'shipping_address' => '42 Sample Circuit Road, Demo City',
                    'contact_number' => '+1 555 010 1000',
                    'subtotal' => 0,
                    'shipping_fee' => 0,
                    'tax' => 0,
                    'grand_total' => 0,
                    'total' => 0,
                    'shipped_at' => in_array($status, ['shipped', 'delivered'], true) ? now()->subDays($ageInDays)->addHours(2) : null,
                    'delivered_at' => $status === 'delivered' ? now()->subDays($ageInDays)->addHours(4) : null,
                    'cancelled_at' => $status === 'cancelled' ? now()->subDays($ageInDays)->addHours(1) : null,
                    'created_at' => now()->subDays($ageInDays),
                    'updated_at' => now()->subDays($ageInDays),
                ],
            );
            $order->forceFill([
                'created_at' => now()->subDays($ageInDays),
                'updated_at' => now()->subDays($ageInDays),
            ])->save();

            $subtotal = 0;
            $seededProductIds = [];
            foreach ($items as $productIndex => $quantity) {
                $product = $catalogProducts[$productIndex];
                $seededProductIds[] = $product->id;
                $unitPrice = (float) ($product->sale_price ?? $product->price);
                $order->items()->updateOrCreate(
                    ['product_id' => $product->id],
                    [
                        'product_name' => $product->name,
                        'sku' => $product->sku,
                        'quantity' => $quantity,
                        'unit_price' => $unitPrice,
                        'line_total' => $unitPrice * $quantity,
                    ],
                );
                $subtotal += $unitPrice * $quantity;
            }
            $order->items()
                ->when($seededProductIds !== [], fn ($query) => $query->whereNotIn('product_id', $seededProductIds))
                ->delete();
            $total = $subtotal;
            $order->update([
                'subtotal' => $subtotal,
                'grand_total' => $total,
                'total' => $total,
            ]);

            OrderStatusHistory::query()->where('order_id', $order->id)->delete();
            $fromStatus = null;
            foreach ($historyStatuses as $step => $toStatus) {
                OrderStatusHistory::create([
                    'order_id' => $order->id,
                    'from_status' => $fromStatus,
                    'to_status' => $toStatus,
                    'changed_by' => $step === 0 || ! $admin ? $reviewer->id : $admin->id,
                    'note' => null,
                    'created_at' => now()->subDays($ageInDays)->addMinutes($step),
                ]);
                $fromStatus = $toStatus;
            }
        }

        foreach ($reviewers as $reviewer) {
            $reviewer->notifications()->delete();
        }
        if ($admin) {
            $admin->notifications()->delete();
        }

        foreach (Order::query()->whereIn('order_number', collect($orderSpecs)->pluck(0))->get() as $order) {
            $customer = $order->user;
            if ($customer) {
                $customer->notifications()->create([
                    'id' => (string) Str::uuid(),
                    'type' => OrderPlacedNotification::class,
                    'data' => (new OrderPlacedNotification($order))->toArray($customer),
                ]);
            }
            if ($admin) {
                $admin->notifications()->create([
                    'id' => (string) Str::uuid(),
                    'type' => NewOrderNotification::class,
                    'data' => (new NewOrderNotification($order))->toArray($admin),
                ]);
            }
        }
    }
}
