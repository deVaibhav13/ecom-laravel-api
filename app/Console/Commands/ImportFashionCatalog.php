<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\ProductImageStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class ImportFashionCatalog extends Command
{
    protected $signature = 'catalog:import-fashion {directory : Private folder containing fashion-100-products.csv and images/}
        {--vendor= : Approved Sample Shop user ID}
        {--replace-demo : Remove only recognized unused test records}
        {--apply : Commit after validation instead of previewing}';

    protected $description = 'Import the Sample Shop fashion test catalog, with 100 units per SKU and a 499 fallback for unpriced items';

    public function handle(ProductImageStorage $storage): int
    {
        $directory = rtrim($this->argument('directory'), '/');
        $vendor = User::where('role', 'vendor')->where('is_active', true)
            ->whereHas('vendorProfile', fn ($query) => $query->where('status', 'approved')->where('business_name', 'Sample Shop'))
            ->find($this->option('vendor'));
        if (! $vendor) {
            $this->error('Specify --vendor with the approved Sample Shop user ID.');

            return self::FAILURE;
        }
        $rows = $this->readCsv($directory);
        $categories = array_unique(array_column($rows, 'category'));
        $this->info(count($rows).' rows, '.count($categories).' categories, '.count(array_filter($rows, fn ($row) => $row['selling_price'] == 0)).' temporary INR 499 prices.');
        $this->info('Vendor '.$vendor->id.' Sample Shop. New stock: 100 each. Existing SKUs are skipped.');
        if (! $this->option('apply')) {
            $this->info('Preview only. Use --apply to write.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($vendor, $rows, $categories, $directory, $storage) {
            User::lockForUpdate()->findOrFail($vendor->id);
            if ($this->option('replace-demo')) {
                $this->removeDemoRecords($storage);
            }
            $ids = [];
            foreach ($categories as $index => $name) {
                $category = Category::firstOrCreate(['parent_id' => null, 'name' => $name], ['sort_order' => $index + 1, 'is_active' => true]);
                if (! $category->is_active) {
                    throw new RuntimeException("Inactive category: $name");
                }
                $ids[$name] = $category->id;
            }
            $this->info('Categories ready. Importing products.');
            $created = 0;
            $images = 0;
            foreach ($rows as $row) {
                $sku = 'FASHION-'.$row['uuid'];
                $existing = Product::withTrashed()->without('images')->where('vendor_id', $vendor->id)->where('sku', $sku)->first();
                if ($existing) {
                    if ($existing->trashed() || $existing->name !== $row['title']) {
                        throw new RuntimeException("Conflicting SKU: $sku");
                    }

                    continue;
                }
                $price = $row['selling_price'] > 0 ? $row['selling_price'] : 499;
                $product = Product::create([
                    'name' => $row['title'], 'sku' => $sku, 'category_id' => $ids[$row['category']],
                    'vendor_id' => $vendor->id, 'stock' => 100, 'price' => $price,
                    'compare_at_price' => $row['mrp'] > $price ? $row['mrp'] : null,
                    'status' => 'active', 'is_active' => true, 'description' => $this->description($row),
                ]);
                $created++;
                $sequence = 0;
                for ($i = 1; $i <= 8; $i++) {
                    $file = $directory.'/images/'.$row['uuid']."-$i.img";
                    if (! is_file($file)) {
                        continue;
                    }
                    if (is_link($file) || filesize($file) > 2097152) {
                        throw new RuntimeException("Invalid image for $sku");
                    }
                    $encoded = $storage->encode(file_get_contents($file));
                    $product->images()->create(['path' => $storage->store($encoded), 'is_primary' => $sequence === 0, 'sort_order' => ++$sequence]);
                    $images++;
                }
            }
            $this->info("Created $created products and $images images.");
        });

        return self::SUCCESS;
    }

    private function readCsv(string $directory): array
    {
        $file = fopen($directory.'/fashion-100-products.csv', 'rb');
        $header = fgetcsv($file, 0, ',', '"', '');
        if (! $header) {
            throw new RuntimeException('Missing CSV header.');
        }
        $header[0] = Str::after($header[0], "\xEF\xBB\xBF");
        $rows = [];
        while (($values = fgetcsv($file, 0, ',', '"', '')) !== false) {
            if ($values === [null]) {
                continue;
            }
            $row = array_combine($header, array_map('trim', $values));
            if (! preg_match('/^[a-zA-Z0-9-]{1,80}$/D', $row['uuid']) || isset($rows[$row['uuid']]) ||
                $row['title'] === '' || $row['category'] === '' || ! is_numeric($row['selling_price']) || $row['selling_price'] < 0 || ! is_numeric($row['mrp'])) {
                throw new RuntimeException('Invalid or duplicate CSV record at row '.(count($rows) + 2));
            }
            $row['category'] = match ($row['category']) {
                '830313003' => 'Pyjama Sets',
                '830316018','Tshirts' => 'T-Shirts',
                'men_Slippers' => "Men's Slippers",'women_Slippers' => "Women's Slippers",
                'men_Sandals' => "Men's Sandals",'women_Sandals' => "Women's Sandals",
                'men_Sports' => "Men's Sports Shoes",'men_Formals' => "Men's Formal Shoes",
                'men_Casuals' => "Men's Casual Shoes",'men_Boots' => "Men's Boots",
                'Dungarees &Playsuits' => 'Dungarees & Playsuits',
                default => $row['category'],
            };
            $rows[$row['uuid']] = $row;
        }
        fclose($file);
        if (! $rows) {
            throw new RuntimeException('No CSV records.');
        }

        return $rows;
    }

    private function description(array $row): string
    {
        $lines = ['Brand: '.$row['brand']];
        foreach (['size' => 'Size', 'colour' => 'Colour'] as $key => $label) {
            if ($row[$key] !== '') {
                $lines[] = $label.': '.$row[$key];
            }
        }
        $details = json_decode($row['product_detials'], true);
        if (is_array($details)) {
            array_walk_recursive($details, function ($value, $key) use (&$lines) {
                $lines[] = (is_string($key) ? $key.': ' : '').$value;
            });
        } else {
            $lines[] = $row['product_detials'];
        }

        return implode("\n", array_filter($lines));
    }

    private function removeDemoRecords(ProductImageStorage $storage): void
    {
        foreach ([['Redmi Note 13', 'RN13-BLK', 'Ravi Traders'], ['Classic shirt', '{{sku}}', 'Sample Shop']] as [$name,$sku,$shop]) {
            $product = Product::where('name', $name)->where('sku', $sku)->where('status', 'pending')
                ->whereHas('vendor.vendorProfile', fn ($query) => $query->where('business_name', $shop))->lockForUpdate()->first();
            if (! $product) {
                continue;
            }
            foreach (['order_items', 'cart_items', 'wishlist_items', 'reviews', 'recent_product_views'] as $table) {
                if (DB::table($table)->where('product_id', $product->id)->exists()) {
                    throw new RuntimeException("Cannot remove $name with linked $table records.");
                }
            }
            $paths = $product->images->pluck('path');
            $product->forceDelete();
            foreach ($paths as $path) {
                if (str_starts_with($path, 'db:')) {
                    $storage->removeIfUnused($path);
                }
            }
        }
        $demo = ['Electronics' => ['Mobiles', 'Laptops', 'Headphones'], 'Fashion' => ['Men', 'Women', 'Kids'], 'Home & Kitchen' => ['Furniture', 'Cookware'], 'Books' => []];
        foreach ($demo as $name => $children) {
            $parent = Category::whereNull('parent_id')->where('name', $name)->first();
            if (! $parent) {
                continue;
            }
            foreach ($parent->children()->whereIn('name', $children)->get()->push($parent) as $category) {
                if (! $category->children()->exists() && ! DB::table('products')->where('category_id',$category->id)->exists()) {
                    $category->delete();
                }
            }
        }
    }
}
