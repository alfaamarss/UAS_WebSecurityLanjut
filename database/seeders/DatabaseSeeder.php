<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\AcademicPeriod;
use App\Models\Course;
use App\Models\Document;
use App\Models\Grade;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $defaultPassword = (string) env('SEED_DEFAULT_PASSWORD', 'CampusConnect#2026');

        $admin = $this->upsertUser(
            email: 'admin@campusconnect.ac.id',
            name: 'Admin Akademik',
            phone: '081100000001',
            password: $defaultPassword,
            role: UserRole::Admin,
            isAdmin: true,
        );

        $lecturerA = $this->upsertUser(
            email: 'dosen.a@campusconnect.ac.id',
            name: 'Dr. Budi Santoso',
            phone: '081100000002',
            password: $defaultPassword,
            role: UserRole::Lecturer,
        );

        $lecturerB = $this->upsertUser(
            email: 'dosen.b@campusconnect.ac.id',
            name: 'Dr. Siti Rahmawati',
            phone: '081100000003',
            password: $defaultPassword,
            role: UserRole::Lecturer,
        );

        $studentA = $this->upsertUser(
            email: 'mahasiswa.a@campusconnect.ac.id',
            name: 'Andi Pratama',
            phone: '081200000001',
            password: $defaultPassword,
            role: UserRole::Student,
        );

        $studentB = $this->upsertUser(
            email: 'mahasiswa.b@campusconnect.ac.id',
            name: 'Dewi Lestari',
            phone: '081200000002',
            password: $defaultPassword,
            role: UserRole::Student,
        );

        $openPeriod = AcademicPeriod::query()->updateOrCreate(
            ['code' => '2026-1'],
            [
                'name' => 'Ganjil 2026/2027',
                'is_active' => true,
                'is_grade_entry_open' => true,
                'starts_at' => '2026-09-01',
                'ends_at' => '2027-01-31',
            ]
        );

        $closedPeriod = AcademicPeriod::query()->updateOrCreate(
            ['code' => '2025-2'],
            [
                'name' => 'Genap 2025/2026',
                'is_active' => false,
                'is_grade_entry_open' => false,
                'starts_at' => '2026-02-01',
                'ends_at' => '2026-06-30',
            ]
        );

        $courseA = Course::query()->updateOrCreate(
            ['code' => 'IF401'],
            [
                'name' => 'Web Security Lanjut',
                'credits' => 3,
                'lecturer_id' => $lecturerA->id,
            ]
        );

        $courseB = Course::query()->updateOrCreate(
            ['code' => 'IF402'],
            [
                'name' => 'Kriptografi Terapan',
                'credits' => 3,
                'lecturer_id' => $lecturerB->id,
            ]
        );

        // Open period grades
        Grade::query()->updateOrCreate(
            [
                'student_id' => $studentA->id,
                'course_id' => $courseA->id,
                'academic_period_id' => $openPeriod->id,
            ],
            [
                'score' => 88.50,
                'letter_grade' => 'A',
                'notes' => 'Nilai sementara UTS + Tugas',
            ]
        );

        Grade::query()->updateOrCreate(
            [
                'student_id' => $studentB->id,
                'course_id' => $courseB->id,
                'academic_period_id' => $openPeriod->id,
            ],
            [
                'score' => 81.00,
                'letter_grade' => 'A-',
                'notes' => 'Nilai sementara praktikum',
            ]
        );

        // Closed period grade (to test period lock enforcement)
        Grade::query()->updateOrCreate(
            [
                'student_id' => $studentA->id,
                'course_id' => $courseA->id,
                'academic_period_id' => $closedPeriod->id,
            ],
            [
                'score' => 79.00,
                'letter_grade' => 'B+',
                'notes' => 'Nilai final periode tertutup',
            ]
        );

        // Sample private documents stored on local disk (outside public/)
        $this->seedPrivateDocument($studentA, 'KRS Ganjil 2026', 'krs-andi.pdf');
        $this->seedPrivateDocument($studentB, 'Transkrip Sementara', 'transkrip-dewi.pdf');
    }

    private function upsertUser(
        string $email,
        string $name,
        string $phone,
        string $password,
        UserRole $role,
        bool $isAdmin = false,
    ): User {
        $user = User::query()->firstOrNew(['email' => $email]);
        $user->forceFill([
            'name' => $name,
            'phone' => $phone,
            'password' => Hash::make($password),
            'role' => $role,
            'is_admin' => $isAdmin,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $user->save();

        return $user;
    }

    private function seedPrivateDocument(User $owner, string $title, string $originalFilename): void
    {
        if (Document::query()->where('user_id', $owner->id)->where('original_filename', $originalFilename)->exists()) {
            return;
        }

        $uuidFilename = Str::uuid()->toString().'.pdf';
        $storagePath = 'documents/'.$uuidFilename;
        $dummyPdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";

        Storage::disk('local')->put($storagePath, $dummyPdf);

        Document::query()->create([
            'user_id' => $owner->id,
            'title' => $title,
            'original_filename' => $originalFilename,
            'stored_filename' => $uuidFilename,
            'storage_path' => $storagePath,
            'mime_type' => 'application/pdf',
            'size_bytes' => strlen($dummyPdf),
        ]);
    }
}
