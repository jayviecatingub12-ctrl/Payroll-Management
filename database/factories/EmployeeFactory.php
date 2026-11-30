<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Shared\Enums\EmploymentStatus;
use App\Shared\Enums\EmploymentType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * Test/development data only — this factory is never invoked automatically
     * against a real/production database. Values are schema-valid: unique
     * employee_number and work_email, CHECK-constrained employment
     * status/type, and separation_date NULL by default. The sensitive
     * government-ID columns are intentionally never generated (their encrypted
     * handling is a later step).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_number' => fake()->unique()->numerify('EMP-#######'),
            'first_name' => fake()->firstName(),
            'middle_name' => fake()->optional(0.4)->lastName(),
            'last_name' => fake()->lastName(),
            'suffix' => fake()->optional(0.1)->suffix(),
            'preferred_name' => fake()->optional(0.3)->firstName(),
            'date_of_birth' => fake()->dateTimeBetween('-60 years', '-18 years')->format('Y-m-d'),
            'work_email' => fake()->unique()->safeEmail(),
            'personal_email' => fake()->optional(0.5)->safeEmail(),
            'phone' => fake()->optional(0.8)->numerify('09## ### ####'),
            'department' => fake()->optional(0.8)->randomElement([
                'Engineering', 'Operations', 'Finance', 'Human Resources', 'Sales', 'Procurement',
            ]),
            'position' => fake()->optional(0.8)->jobTitle(),
            'employment_status' => EmploymentStatus::Active->value,
            'employment_type' => fake()->randomElement(EmploymentType::values()),
            'hire_date' => fake()->dateTimeBetween('-10 years', 'now')->format('Y-m-d'),
            'separation_date' => null,
            'remarks' => null,
        ];
    }

    /**
     * Indicate a separated record with a separation date on/after hire date.
     */
    public function separated(): static
    {
        return $this->state(fn (): array => [
            'hire_date' => fake()->dateTimeBetween('-5 years', '-1 year')->format('Y-m-d'),
            'separation_date' => now()->format('Y-m-d'),
            'employment_status' => EmploymentStatus::Separated->value,
        ]);
    }
}
