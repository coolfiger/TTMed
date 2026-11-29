<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        Schema::connection('tenant')->create('specialties', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Pre-populate with specialties common in Trinidad & Tobago
        DB::connection('tenant')->table('specialties')->insert(array_map(
            fn (string $name) => ['name' => $name, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            [
                'General Practice',
                'Family Medicine',
                'Internal Medicine',
                'Paediatrics',
                'Obstetrics & Gynaecology',
                'General Surgery',
                'Orthopaedic Surgery',
                'Cardiology',
                'Neurology',
                'Psychiatry',
                'Ophthalmology',
                'Ear, Nose & Throat (ENT)',
                'Dermatology',
                'Radiology',
                'Anaesthesiology',
                'Emergency Medicine',
                'Oncology',
                'Urology',
                'Gastroenterology',
                'Pulmonology',
                'Rheumatology',
                'Nephrology',
                'Endocrinology',
                'Haematology',
                'Infectious Diseases',
                'Physical Medicine & Rehabilitation',
                'Pathology',
                'Community Medicine',
                'Oral & Maxillofacial Surgery',
                'Plastic & Reconstructive Surgery',
                'Vascular Surgery',
                'Neonatology',
                'Geriatrics',
                'Sports Medicine',
                'Occupational Medicine',
            ]
        ));
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('specialties');
    }
};
