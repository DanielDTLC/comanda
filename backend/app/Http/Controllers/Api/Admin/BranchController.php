<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BranchController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => Branch::query()->orderBy('name')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->save($request, new Branch)], 201);
    }

    public function update(Request $request, Branch $branch): JsonResponse
    {
        return response()->json(['data' => $this->save($request, $branch)]);
    }

    private function save(Request $request, Branch $branch): Branch
    {
        $required = $branch->exists ? 'sometimes' : 'required';
        $branch->fill($request->validate([
            'name' => [$required, 'string', 'max:255'],
            'address' => [$required, 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'lat' => [$required, 'numeric', 'between:-90,90'],
            'lng' => [$required, 'numeric', 'between:-180,180'],
            'opens_at' => [$required, 'date_format:H:i'],
            'closes_at' => [$required, 'date_format:H:i'],
            'delivery_radius_km' => [$required, 'numeric', 'between:0.5,100'],
            'delivery_base_cents' => [$required, 'integer', 'between:0,100000'],
            'delivery_per_km_cents' => [$required, 'integer', 'between:0,100000'],
            'is_active' => ['sometimes', 'boolean'],
            'sri_establishment' => ['sometimes', 'regex:/^\d{3}$/', Rule::unique('branches')->where('sri_emission_point', $request->input('sri_emission_point', $branch->sri_emission_point))->ignore($branch)],
            'sri_emission_point' => ['sometimes', 'regex:/^\d{3}$/'],
        ]))->save();

        return $branch->refresh();
    }
}
