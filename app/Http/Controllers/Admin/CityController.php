<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AdminNavigation;
use App\Models\City;
use Illuminate\Http\Request;

class CityController extends Controller
{
    public function index()
    {
        $cities = City::orderBy('sort_order')->orderBy('name')->paginate(50);
        return view('admin.cities.index', compact('cities'));
    }

    public function create()
    {
        return view('admin.cities.create');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120|unique:cities,name',
            'sort_order' => 'nullable|integer|min:0',
            'is_active' => 'nullable|boolean',
        ]);
        City::create([
            'name' => $data['name'],
            'sort_order' => $data['sort_order'] ?? 0,
            'is_active' => $request->boolean('is_active', true),
        ]);
        return redirect()->to(AdminNavigation::back(route('admin.cities.index')))->with('success', 'City added.');
    }

    public function edit(City $city)
    {
        return view('admin.cities.edit', compact('city'));
    }

    public function update(Request $request, City $city)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120|unique:cities,name,' . $city->id,
            'sort_order' => 'nullable|integer|min:0',
            'is_active' => 'nullable|boolean',
        ]);
        $city->update([
            'name' => $data['name'],
            'sort_order' => $data['sort_order'] ?? 0,
            'is_active' => $request->boolean('is_active'),
        ]);
        return redirect()->to(AdminNavigation::back(route('admin.cities.index')))->with('success', 'City updated.');
    }

    public function destroy(Request $request, City $city)
    {
        $city->delete();
        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.cities.index')->with('success', 'City deleted.');
    }

    public function toggle(City $city)
    {
        $city->update(['is_active' => !$city->is_active]);
        return back()->with('success', 'City status updated.');
    }
}
