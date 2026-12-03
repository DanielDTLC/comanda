<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\CatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class ProductController extends Controller
{
    public function __construct(private CatalogService $catalog) {}

    public function index(): JsonResponse
    {
        return response()->json(Product::query()->with(['category', 'options'])->orderBy('id')->cursorPaginate(50));
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->save($request, new Product)], 201);
    }

    public function update(Request $request, Product $product): JsonResponse
    {
        return response()->json(['data' => $this->save($request, $product)]);
    }

    /** No se borra: se desactiva, porque los pedidos anteriores lo referencian. */
    public function destroy(Product $product): Response
    {
        $product->update(['is_active' => false]);
        $this->catalog->invalidate();

        return response()->noContent();
    }

    private function save(Request $request, Product $product): Product
    {
        $required = $product->exists ? 'sometimes' : 'required';
        $data = $request->validate([
            'category_id' => [$required, 'integer', 'exists:categories,id'],
            'name' => [$required, 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'price_cents' => [$required, 'integer', 'min:0', 'max:10000000'],
            'image_url' => ['nullable', 'url:https', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'options' => ['sometimes', 'array', 'max:30'],
            'options.*.name' => ['required', 'string', 'max:255'],
            'options.*.price_cents' => ['required', 'integer', 'min:0', 'max:1000000'],
        ]);

        DB::transaction(function () use ($product, $data) {
            $product->fill(Arr::except($data, 'options'))->save();
            if (isset($data['options'])) {
                // La lista enviada reemplaza a la anterior; los pedidos guardan su propia copia de los extras.
                $product->options()->delete();
                $product->options()->createMany($data['options']);
            }
        });
        $this->catalog->invalidate();

        return $product->load('options');
    }
}
