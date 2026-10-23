<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach ($this->departments() as $department) {
            $existing = DB::table('departments')
                ->where('slug', $department['slug'])
                ->first();

            $values = [
                'name' => $department['name'],
                'sort_order' => $existing?->sort_order ?? $department['sort_order'],
                'is_active' => true,
                'updated_at' => now(),
            ];

            if (! $existing) {
                $values['created_at'] = now();
            }

            DB::table('departments')->updateOrInsert(
                ['slug' => $department['slug']],
                $values,
            );
        }
    }

    public function down(): void
    {
        // These departments may be referenced by jobs, assignments, users, and machines.
    }

    /**
     * @return array<int, array{name: string, slug: string, sort_order: int}>
     */
    private function departments(): array
    {
        return [
            ['name' => 'Design Department', 'slug' => 'design', 'sort_order' => 2],
            ['name' => 'Printing / Production', 'slug' => 'printing', 'sort_order' => 3],
            ['name' => 'Branding / Finishing', 'slug' => 'branding_finishing', 'sort_order' => 4],
            ['name' => 'Delivery / Logistics', 'slug' => 'delivery', 'sort_order' => 5],
        ];
    }
};
