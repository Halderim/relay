<?php

namespace App\Http\Controllers\Chat;

use App\Http\Controllers\Controller;
use App\Http\Requests\Chat\StoreCategoryRequest;
use App\Http\Requests\Chat\UpdateCategoryRequest;
use App\Models\Category;
use App\Models\Channel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CategoryController extends Controller
{
    public function store(StoreCategoryRequest $request): RedirectResponse
    {
        Category::createLast($request->string('name')->toString());

        return back();
    }

    public function update(UpdateCategoryRequest $request, Category $category): RedirectResponse
    {
        $category->update(['name' => $request->string('name')->toString()]);

        return back();
    }

    public function move(Request $request, Category $category): RedirectResponse
    {
        Gate::authorize('manage', Channel::class);

        $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]]);
        $category->move($request->string('direction')->toString());

        return back();
    }

    /**
     * Only an empty Category can be deleted, so deleting one never takes Channels
     * and their Messages with it by accident.
     */
    public function destroy(Category $category): RedirectResponse
    {
        Gate::authorize('manage', Channel::class);

        if ($category->channels()->exists()) {
            throw ValidationException::withMessages(['category' => __('chat.category_not_empty')]);
        }

        $category->delete();

        return back();
    }
}
