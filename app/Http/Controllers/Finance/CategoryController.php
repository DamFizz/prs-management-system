<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PaymentCategory;
use App\Models\StoredFile;
use App\Services\DataEraser;
use App\Services\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CategoryController extends Controller
{
    public function index(): View
    {
        return view('finance.categories.index', [
            'categories' => PaymentCategory::withCount(['submissions', 'submissions as pending_count' => fn ($q) => $q->where('status', 'pending')])->orderByDesc('is_active')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('finance.categories.form', ['category' => new PaymentCategory(['is_active' => true, 'qr_enabled' => true, 'online_enabled' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['qr_file_id'] = $request->hasFile('qr') ? StoredFile::storeUpload($request->file('qr'), 'qr')->id : null;
        $category = PaymentCategory::create($data + ['created_by' => $request->user()->id]);

        AuditLog::record('category_created', 'finance', "Created payment category {$category->name} (RM {$category->amount})");

        return redirect()->route('finance.categories.index')->with('success', 'Payment category created.');
    }

    public function edit(PaymentCategory $category): View
    {
        return view('finance.categories.form', ['category' => $category]);
    }

    public function update(Request $request, PaymentCategory $category): RedirectResponse
    {
        $data = $this->validated($request);
        $oldAmount = $category->amount;

        if ($request->hasFile('qr')) {
            $old = $category->qrFile;
            $data['qr_file_id'] = StoredFile::storeUpload($request->file('qr'), 'qr')->id;
            $old?->delete();
        }

        $category->update($data);
        AuditLog::record('category_updated', 'finance', "Updated payment category {$category->name}", ['amount_from' => $oldAmount, 'amount_to' => $category->amount]);

        return redirect()->route('finance.categories.index')->with('success', 'Payment category updated. Submissions already made keep the amount they were made with.');
    }

    /**
     * How many of each variant people ordered — for buying shirts etc.
     */
    public function orders(PaymentCategory $category, PaymentService $payments): View
    {
        return view('finance.categories.orders', [
            'category' => $category,
            'counts' => $payments->variantCounts($category),
        ]);
    }

    public function destroy(PaymentCategory $category): RedirectResponse
    {
        $count = $category->submissions()->count();
        app(DataEraser::class)->deleteCategory($category);
        AuditLog::record('category_deleted', 'finance', "Permanently deleted payment category {$category->name} with {$count} payment(s)");

        return redirect()->route('finance.categories.index')->with('success', "\"{$category->name}\" deleted permanently.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'amount' => ['required', 'numeric', 'min:0', 'max:100000'],
            'allow_quantity' => ['nullable', 'boolean'],
            'options' => ['nullable', 'array', 'max:4'],
            'options.*.name' => ['nullable', 'string', 'max:40'],
            'options.*.choices' => ['nullable', 'array', 'max:30'],
            'options.*.choices.*.label' => ['nullable', 'string', 'max:40'],
            'options.*.choices.*.price' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'due_date' => ['nullable', 'date'],
            'is_active' => ['nullable', 'boolean'],
            'qr_enabled' => ['nullable', 'boolean'],
            'online_enabled' => ['nullable', 'boolean'],
            'qr' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:4096'],
        ]);

        unset($data['qr']);
        $data['is_active'] = $request->boolean('is_active');
        $data['qr_enabled'] = $request->boolean('qr_enabled', true);
        $data['online_enabled'] = $request->boolean('online_enabled', true);
        $data['allow_quantity'] = $request->boolean('allow_quantity');

        // Keep only filled-in groups and choices.
        $groups = [];
        foreach ($data['options'] ?? [] as $group) {
            $choices = [];
            foreach ($group['choices'] ?? [] as $choice) {
                if (filled($choice['label'] ?? null)) {
                    $choices[] = ['label' => trim($choice['label']), 'price' => round((float) ($choice['price'] ?? 0), 2)];
                }
            }
            if (filled($group['name'] ?? null) && $choices !== []) {
                $groups[] = ['name' => trim($group['name']), 'choices' => $choices];
            }
        }
        $data['options'] = $groups ?: null;

        if (! $groups && (float) $data['amount'] <= 0) {
            throw ValidationException::withMessages(['amount' => 'Enter the amount to pay (or add options with prices).']);
        }

        return $data;
    }
}
