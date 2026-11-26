<?php

namespace App\Services;

use App\Models\Budget;
use App\Models\Category;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class BudgetService
{
    public function create(User $user, array $data): Budget
    {
        return $this->save($user, null, $data);
    }

    public function update(User $user, Budget $budget, array $data): Budget
    {
        return $this->save($user, $budget, $data);
    }

    private function save(User $user, ?Budget $budget, array $data): Budget
    {
        $data = Validator::make($data, [
            'scope' => ['required', 'in:overall,category'],
            'category_id' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'max:100'],
            'amount_limit' => ['required', 'integer', 'min:1'],
            'period_start' => ['required', 'date_format:Y-m-d'],
            'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start'],
        ])->validate();

        $categoryId = $data['scope'] === 'category' ? ($data['category_id'] ?? null) : null;

        if ($data['scope'] === 'overall' && ($data['category_id'] ?? null) !== null) {
            throw ValidationException::withMessages([
                'category_id' => 'An overall budget must not have a category.',
            ]);
        }

        return DB::transaction(function () use ($user, $budget, $data, $categoryId) {
            User::whereKey($user->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($budget) {
                $budget = $user->budgets()
                    ->whereKey($budget->getKey())
                    ->lockForUpdate()
                    ->first();

                if (! $budget) {
                    throw ValidationException::withMessages([
                        'budget' => 'Budget not found.',
                    ]);
                }
            }

            if ($data['scope'] === 'category') {
                $category = Category::query()
                    ->whereKey($categoryId)
                    ->where('user_id', $user->id)
                    ->where('type', 'expense')
                    ->lockForUpdate()
                    ->first();

                if (! $category || ! $category->is_active) {
                    throw ValidationException::withMessages([
                        'category_id' => 'The category must be an active expense category owned by you.',
                    ]);
                }
            }

            $overlap = Budget::query()
                ->where('user_id', $user->id)
                ->where('scope', $data['scope'])
                ->where('period_start', '<=', $data['period_end'])
                ->where('period_end', '>=', $data['period_start']);

            if ($data['scope'] === 'category') {
                $overlap->where('category_id', $categoryId);
            }

            if ($budget) {
                $overlap->whereKeyNot($budget->id);
            }

            if ($overlap->exists()) {
                throw ValidationException::withMessages([
                    'period_start' => 'This budget period overlaps an existing budget.',
                ]);
            }

            $payload = [
                'category_id' => $categoryId,
                'scope' => $data['scope'],
                'name' => $data['name'],
                'amount_limit' => $data['amount_limit'],
                'period_start' => $data['period_start'],
                'period_end' => $data['period_end'],
            ];

            if ($budget) {
                $budget->update($payload);

                return $budget;
            }

            return $user->budgets()->create($payload);
        });
    }
}
