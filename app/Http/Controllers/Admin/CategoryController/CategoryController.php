<?php

namespace App\Http\Controllers\Admin\CategoryController;

use App\Http\Controllers\Controller\Controller;
use App\Models\ServiceCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CategoryController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'visibility' => ['nullable', 'in:active,hidden'],
        ]);
        $search = trim($validated['search'] ?? '');

        $categories = ServiceCategory::withCount(['serviceRequests', 'providerServices'])
            ->when(isset($validated['visibility']), fn ($query) => $query->where('is_active', $validated['visibility'] === 'active'))
            ->when($search !== '', function ($query) use ($search) {
                $term = '%' . $search . '%';
                $query->where(function ($query) use ($term) {
                    $query->where('name', 'like', $term)
                        ->orWhere('slug', 'like', $term)
                        ->orWhere('description', 'like', $term);
                });
            })
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('admin.categories.index', [
            'categories' => $categories,
            'search' => $search,
            'visibility' => $validated['visibility'] ?? '',
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['name' => ['required','string','max:100','unique:service_categories,name'], 'description' => ['nullable','string','max:255']]);
        $slug = Str::slug($data['name']);
        if (ServiceCategory::where('slug', $slug)->exists()) {
            throw ValidationException::withMessages(['name' => 'A service category with a similar name already exists.']);
        }
        ServiceCategory::create(['name'=>$data['name'],'slug'=>$slug,'description'=>$data['description'] ?? null,'is_active'=>true]);
        return back()->with('status','Service category created.');
    }

    public function update(Request $request, ServiceCategory $category)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('service_categories', 'name')->ignore($category->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'icon' => ['required', 'string', 'max:50'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
        ]);
        $slug = Str::slug($data['name']);
        if (ServiceCategory::where('slug', $slug)->where('id', '!=', $category->id)->exists()) {
            throw ValidationException::withMessages(['name' => 'A service category with a similar name already exists.']);
        }

        $category->update([
            'name' => $data['name'],
            'slug' => $slug,
            'description' => $data['description'] ?? null,
            'icon' => $data['icon'],
            'sort_order' => $data['sort_order'],
        ]);

        return redirect()->route('admin.categories.index')->with('status', 'Service category updated.');
    }

    public function toggle(ServiceCategory $category)
    {
        $category->update(['is_active' => ! $category->is_active]);
        return back()->with('status', $category->name . ' is now ' . ($category->is_active ? 'active.' : 'hidden.'));
    }

    public function destroy(ServiceCategory $category)
    {
        if ($category->serviceRequests()->exists() || $category->providerServices()->exists()) {
            return back()->withErrors([
                'category' => 'This category is in use and cannot be deleted. Hide it instead to keep existing records intact.',
            ])->withInput([
                '_category_modal' => 'delete',
                '_category_id' => $category->id,
            ]);
        }

        $name = $category->name;
        $category->delete();

        return redirect()->route('admin.categories.index')->with('status', $name . ' was deleted.');
    }
}
