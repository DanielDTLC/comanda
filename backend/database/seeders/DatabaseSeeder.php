<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\BranchProduct;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\User;
use App\Services\CatalogService;
use Illuminate\Database\Seeder;

/** Datos de demostracion. La clave de todos los usuarios es Demo1234 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('Los datos demo usan una clave conocida: no se cargan en producción.');

            return;
        }

        $centro = Branch::create([
            'name' => 'Sucursal Centro', 'address' => 'Av. 10 de Agosto y Colón', 'phone' => '022345678',
            'lat' => -0.2010, 'lng' => -78.4900, 'opens_at' => '00:00', 'closes_at' => '23:59', // abierta para la demo
            'delivery_radius_km' => 6, 'delivery_base_cents' => 150, 'delivery_per_km_cents' => 35,
        ]);
        $norte = Branch::create([
            'name' => 'Sucursal Norte', 'address' => 'Av. De los Shyris', 'phone' => '022987654',
            'lat' => -0.1760, 'lng' => -78.4800, 'opens_at' => '10:00', 'closes_at' => '22:00',
            'delivery_radius_km' => 5, 'delivery_base_cents' => 125, 'delivery_per_km_cents' => 40,
        ]);

        $menu = [
            'Hamburguesas' => [
                ['Clásica', 'Carne, lechuga, tomate y cebolla, con ensalada', 550, [['Queso extra', 75], ['Tocino', 100]], 'clasica.webp'],
                ['Queso fundido', 'Carne suelta, queso fundido y mayonesa, con papas', 690, [['Tocino', 100]], 'queso-fundido.jpg'],
            ],
            'Pizzas' => [
                ['Margarita mediana', 'Tomate, mozzarella y albahaca', 890, [['Borde de queso', 200]], 'margarita.jpg'],
                ['Pepperoni mediana', 'Mozzarella y pepperoni', 990, [['Borde de queso', 200]], 'pepperoni.jpg'],
            ],
            'Bebidas' => [
                ['Limonada con hierbabuena', 'Recién licuada, 500 ml', 200, [], 'limonada.jpg'],
                ['Agua con hielo', 'Vaso de 400 ml', 75, [], 'agua.jpg'],
            ],
        ];
        $position = 0;
        foreach ($menu as $categoryName => $products) {
            $category = Category::create(['name' => $categoryName, 'position' => $position++]);
            foreach ($products as [$name, $description, $price, $options, $image]) {
                $product = $category->products()->create(['name' => $name, 'description' => $description, 'price_cents' => $price, 'image_url' => '/img/'.$image]);
                $product->options()->createMany(array_map(fn ($o) => ['name' => $o[0], 'price_cents' => $o[1]], $options));
                foreach ([$centro, $norte] as $branch) {
                    BranchProduct::create(['branch_id' => $branch->id, 'product_id' => $product->id, 'stock' => 50, 'min_stock' => 10]);
                }
            }
        }

        Coupon::create(['code' => 'BIENVENIDO', 'type' => 'PERCENT', 'value' => 10, 'min_subtotal_cents' => 1000, 'max_uses' => 100]);

        $users = [
            ['Administración', 'admin@demo.test', UserRole::Admin, null],
            ['Caja Centro', 'caja@demo.test', UserRole::Cashier, $centro->id],
            ['Cocina Centro', 'cocina@demo.test', UserRole::Kitchen, $centro->id],
            ['Repartidor Uno', 'repartidor1@demo.test', UserRole::Driver, $centro->id],
            ['Repartidor Dos', 'repartidor2@demo.test', UserRole::Driver, $centro->id],
            ['Auditoría', 'auditor@demo.test', UserRole::Auditor, null],
            ['Cliente Demo', 'cliente@demo.test', UserRole::Customer, null],
        ];
        foreach ($users as [$name, $email, $role, $branchId]) {
            $user = User::create(['name' => $name, 'email' => $email, 'phone' => '0990000000', 'password' => 'Demo1234', 'role' => $role, 'branch_id' => $branchId]);
        }
        $user->addresses()->create(['label' => 'Casa', 'line' => 'La Mariscal, calle Foch', 'reference' => 'Edificio azul', 'lat' => -0.2050, 'lng' => -78.4930]);

        $this->call([DemoCashSeeder::class, DemoOrdersSeeder::class]); // en orden de fecha
        app(CatalogService::class)->invalidate();
    }
}
