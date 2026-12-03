<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Services\CatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function __construct(private CatalogService $catalog) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => Category::query()->orderBy('position')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->save($request, new Category)], 201);
    }

    public function update(Request $request, Category $category): JsonResponse
    {
        return response()->json(['data' => $this->save($request, $category)]);
    }

    private function save(Request $request, Category $category): Category
    {
        $category->fill($request->validate([
            'name' => [$category->exists ? 'sometimes' : 'required', 'string', 'max:255'],
            'position' => ['sometimes', 'integer', 'between:0,1000'],
            'is_active' => ['sometimes', 'boolean'],
        ]))->save();
        $this->catalog->invalidate();

        return $category;
    }
}
