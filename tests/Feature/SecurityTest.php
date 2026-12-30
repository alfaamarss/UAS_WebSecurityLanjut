<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AcademicPeriod;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Document;
use App\Models\Grade;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $lecturerA;

    private User $lecturerB;

    private User $studentA;

    private User $studentB;

    private AcademicPeriod $openPeriod;

    private AcademicPeriod $closedPeriod;

    private Course $courseA;

    private Course $courseB;

    private Grade $gradeStudentACourseAOpen;

    private Grade $gradeStudentBCourseBOpen;

    private Grade $gradeStudentACourseAClosed;

    private Document $documentStudentA;

    private Document $documentStudentB;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');

        $this->admin = $this->createUser('admin@campusconnect.ac.id', 'Admin Akademik', UserRole::Admin, true);
        $this->lecturerA = $this->createUser('dosen.a@campusconnect.ac.id', 'Dosen A', UserRole::Lecturer);
        $this->lecturerB = $this->createUser('dosen.b@campusconnect.ac.id', 'Dosen B', UserRole::Lecturer);
        $this->studentA = $this->createUser('mahasiswa.a@campusconnect.ac.id', 'Mahasiswa A', UserRole::Student);
        $this->studentB = $this->createUser('mahasiswa.b@campusconnect.ac.id', 'Mahasiswa B', UserRole::Student);

        $this->openPeriod = AcademicPeriod::query()->create([
            'code' => '2026-1',
            'name' => 'Ganjil 2026/2027',
            'is_active' => true,
            'is_grade_entry_open' => true,
            'starts_at' => '2026-09-01',
            'ends_at' => '2027-01-31',
        ]);

        $this->closedPeriod = AcademicPeriod::query()->create([
            'code' => '2025-2',
            'name' => 'Genap 2025/2026',
            'is_active' => false,
            'is_grade_entry_open' => false,
            'starts_at' => '2026-02-01',
            'ends_at' => '2026-06-30',
        ]);

        $this->courseA = Course::query()->create([
            'code' => 'IF401',
            'name' => 'Web Security Lanjut',
            'credits' => 3,
            'lecturer_id' => $this->lecturerA->id,
        ]);

        $this->courseB = Course::query()->create([
            'code' => 'IF402',
            'name' => 'Kriptografi Terapan',
            'credits' => 3,
            'lecturer_id' => $this->lecturerB->id,
        ]);

        $this->gradeStudentACourseAOpen = Grade::query()->create([
            'student_id' => $this->studentA->id,
            'course_id' => $this->courseA->id,
            'academic_period_id' => $this->openPeriod->id,
            'score' => 85.00,
            'letter_grade' => 'A',
            'notes' => 'Initial score',
        ]);

        $this->gradeStudentBCourseBOpen = Grade::query()->create([
            'student_id' => $this->studentB->id,
            'course_id' => $this->courseB->id,
            'academic_period_id' => $this->openPeriod->id,
            'score' => 78.00,
            'letter_grade' => 'B+',
            'notes' => 'Initial score B',
        ]);

        $this->gradeStudentACourseAClosed = Grade::query()->create([
            'student_id' => $this->studentA->id,
            'course_id' => $this->courseA->id,
            'academic_period_id' => $this->closedPeriod->id,
            'score' => 80.00,
            'letter_grade' => 'A-',
            'notes' => 'Finalized score',
        ]);

        $this->documentStudentA = $this->createPrivateDocument($this->studentA, 'KRS Mahasiswa A', 'krs-a.pdf');
        $this->documentStudentB = $this->createPrivateDocument($this->studentB, 'Transkrip Mahasiswa B', 'transkrip-b.pdf');
    }

    public function test_student_a_cannot_access_student_b_grades(): void
    {
        Sanctum::actingAs($this->studentA);

        // Direct object access to Student B's grade must be forbidden (403)
        $this->getJson("/api/grades/{$this->gradeStudentBCourseBOpen->id}")
            ->assertForbidden()
            ->assertJsonMissingPath('trace');

        // Scoped list endpoint must only return Student A's grades
        $listResponse = $this->getJson('/api/grades')->assertOk();
        $returnedIds = collect($listResponse->json('data'))->pluck('id')->all();

        $this->assertContains($this->gradeStudentACourseAOpen->id, $returnedIds);
        $this->assertNotContains($this->gradeStudentBCourseBOpen->id, $returnedIds);

        // Student A also cannot modify any grade
        $this->patchJson("/api/grades/{$this->gradeStudentACourseAOpen->id}", [
            'score' => 100,
        ])->assertForbidden();
    }

    public function test_student_a_cannot_access_or_download_student_b_documents(): void
    {
        Sanctum::actingAs($this->studentA);

        // Viewing metadata of Student B's document must be forbidden (403)
        $this->getJson("/api/documents/{$this->documentStudentB->id}")
            ->assertForbidden();

        // Downloading Student B's document must be forbidden (403)
        $this->get("/api/documents/{$this->documentStudentB->id}/download")
            ->assertForbidden();

        // Scoped list must only contain Student A's document
        $listResponse = $this->getJson('/api/documents')->assertOk();
        $returnedIds = collect($listResponse->json('data'))->pluck('id')->all();

        $this->assertSame([$this->documentStudentA->id], $returnedIds);
    }

    public function test_mass_assignment_of_privileged_fields_on_profile_update_is_rejected(): void
    {
        Sanctum::actingAs($this->studentA);

        // Attempt to escalate privileges via Mass Assignment
        $this->patchJson('/api/profile', [
            'name' => 'Hacker Student',
            'phone' => '08123456789',
            'role' => 'admin',
            'is_admin' => true,
            'status' => 'suspended',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['role', 'is_admin', 'status']);

        $this->studentA->refresh();
        $this->assertSame(UserRole::Student, $this->studentA->role);
        $this->assertFalse($this->studentA->is_admin);
        $this->assertSame('active', $this->studentA->status);

        // Valid allowlisted update succeeds and hides sensitive columns
        $this->patchJson('/api/profile', [
            'name' => 'Andi Updated',
            'phone' => '081299998888',
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Andi Updated')
            ->assertJsonPath('data.phone', '081299998888')
            ->assertJsonPath('data.role', 'student')
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.remember_token')
            ->assertJsonMissingPath('data.is_admin');
    }

    public function test_lecturer_a_cannot_update_grade_in_lecturer_b_course(): void
    {
        Sanctum::actingAs($this->lecturerA);

        $this->putJson("/api/grades/{$this->gradeStudentBCourseBOpen->id}", [
            'score' => 95.5,
            'notes' => 'Unauthorized edit attempt',
        ])->assertForbidden();

        $this->gradeStudentBCourseBOpen->refresh();
        $this->assertEquals(78.00, (float) $this->gradeStudentBCourseBOpen->score);
    }

    public function test_lecturer_cannot_update_grade_when_academic_period_is_closed(): void
    {
        Sanctum::actingAs($this->lecturerA);

        $this->patchJson("/api/grades/{$this->gradeStudentACourseAClosed->id}", [
            'score' => 99.0,
            'notes' => 'Late edit attempt',
        ])->assertForbidden();

        $this->gradeStudentACourseAClosed->refresh();
        $this->assertEquals(80.00, (float) $this->gradeStudentACourseAClosed->score);
    }

    public function test_lecturer_can_update_own_course_grade_when_period_open_and_audit_log_is_recorded_without_secrets(): void
    {
        Sanctum::actingAs($this->lecturerA);

        $correlationId = Str::uuid()->toString();

        $this->withHeader('X-Correlation-ID', $correlationId)
            ->patchJson("/api/grades/{$this->gradeStudentACourseAOpen->id}", [
                'score' => 92.5,
                'notes' => 'Nilai akhir setelah UAS',
            ])
            ->assertOk()
            ->assertHeader('X-Correlation-ID', $correlationId)
            ->assertJsonPath('data.score', 92.5)
            ->assertJsonPath('data.letter_grade', 'A');

        $auditLog = AuditLog::query()
            ->where('action', 'grade.updated')
            ->where('object_type', 'grade')
            ->where('object_id', (string) $this->gradeStudentACourseAOpen->id)
            ->first();

        $this->assertNotNull($auditLog);
        $this->assertSame($this->lecturerA->id, $auditLog->actor_id);
        $this->assertSame($correlationId, $auditLog->correlation_id);
        $this->assertEquals(85.0, $auditLog->old_value['score']);
        $this->assertEquals(92.5, $auditLog->new_value['score']);
        $this->assertNotNull($auditLog->created_at);

        // Ensure no credentials/tokens ever leak into audit payload
        $serializedAudit = json_encode($auditLog->toArray());
        $this->assertStringNotContainsString('password', strtolower((string) $serializedAudit));
        $this->assertStringNotContainsString('token', strtolower((string) $serializedAudit));
    }

    public function test_upload_disallowed_file_extension_php_is_rejected(): void
    {
        Sanctum::actingAs($this->studentA);

        $maliciousPhpFile = UploadedFile::fake()->createWithContent(
            'shell.php',
            '<?php system($_GET["cmd"]); ?>',
        );

        $this->postJson('/api/documents', [
            'title' => 'Malicious Script',
            'file' => $maliciousPhpFile,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file']);

        $this->assertDatabaseMissing('documents', [
            'title' => 'Malicious Script',
        ]);
    }

    public function test_valid_document_upload_stored_with_uuid_on_private_local_disk_and_downloadable_by_owner_and_admin(): void
    {
        Sanctum::actingAs($this->studentA);

        $pdfContent = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
        $validPdf = UploadedFile::fake()->createWithContent('sertifikat-prestasi.pdf', $pdfContent);

        $uploadResponse = $this->postJson('/api/documents', [
            'title' => 'Sertifikat Prestasi',
            'file' => $validPdf,
        ])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Sertifikat Prestasi')
            ->assertJsonMissingPath('data.storage_path');

        $documentId = $uploadResponse->json('data.id');
        $document = Document::query()->findOrFail($documentId);

        // Must be stored with UUID filename on private 'local' disk, never on 'public'
        $this->assertMatchesRegularExpression('/^[0-9a-f\-]{36}\.pdf$/i', $document->stored_filename);
        Storage::disk('local')->assertExists($document->storage_path);
        Storage::disk('public')->assertMissing($document->storage_path);

        // Owner can download with hardened headers
        $this->get("/api/documents/{$document->id}/download")
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        // Admin can also download
        Sanctum::actingAs($this->admin);
        $this->get("/api/documents/{$document->id}/download")
            ->assertOk();

        // Another student cannot download
        Sanctum::actingAs($this->studentB);
        $this->get("/api/documents/{$document->id}/download")
            ->assertForbidden();
    }

    public function test_login_uses_argon2id_user_resource_hides_secrets_and_logout_revokes_token(): void
    {
        $this->assertTrue(str_starts_with($this->studentA->password, '$argon2id$'));

        $loginResponse = $this->postJson('/api/auth/login', [
            'email' => $this->studentA->email,
            'password' => 'SecretPass#2026',
            'device_name' => 'phpunit-client',
        ])
            ->assertOk()
            ->assertJsonStructure([
                'message',
                'data' => ['user' => ['id', 'name', 'email', 'phone', 'role', 'status'], 'token', 'token_type'],
            ])
            ->assertJsonMissingPath('data.user.password')
            ->assertJsonMissingPath('data.user.remember_token');

        $token = (string) $loginResponse->json('data.token');

        // Authenticated request with bearer token succeeds
        $this->withToken($token)
            ->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('data.email', $this->studentA->email);

        // Logout revokes token
        $this->withToken($token)
            ->postJson('/api/auth/logout')
            ->assertOk();

        // Clear auth guard cache in same test process and verify revoked token is rejected
        $this->app['auth']->forgetGuards();

        $this->withToken($token)
            ->getJson('/api/profile')
            ->assertUnauthorized();
    }

    public function test_api_error_response_hides_stack_trace(): void
    {
        Sanctum::actingAs($this->studentA);

        $response = $this->getJson('/api/grades/999999');

        $response
            ->assertNotFound()
            ->assertJsonPath('message', 'Resource not found.')
            ->assertJsonMissingPath('trace')
            ->assertJsonMissingPath('exception')
            ->assertJsonMissingPath('file')
            ->assertJsonMissingPath('line');
    }

    public function test_swagger_docs_available_when_enabled_and_hidden_when_disabled(): void
    {
        config(['app.swagger_enabled' => true]);

        $this->get('/api/docs')
            ->assertOk()
            ->assertSee('CampusConnect Secure REST API');

        $this->getJson('/api/docs/openapi.json')
            ->assertOk()
            ->assertJsonPath('openapi', '3.0.3')
            ->assertJsonPath('info.title', 'CampusConnect Secure REST API');

        // Minimize Attack Surface: disabled in production
        config(['app.swagger_enabled' => false]);

        $this->get('/api/docs')->assertNotFound();
        $this->getJson('/api/docs/openapi.json')->assertNotFound();
    }

    private function createUser(string $email, string $name, UserRole $role, bool $isAdmin = false): User
    {
        $user = new User;
        $user->forceFill([
            'name' => $name,
            'email' => $email,
            'phone' => '081200000000',
            'password' => Hash::make('SecretPass#2026'),
            'role' => $role,
            'is_admin' => $isAdmin,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $user->save();

        return $user;
    }

    private function createPrivateDocument(User $owner, string $title, string $originalName): Document
    {
        $uuidFilename = Str::uuid()->toString().'.pdf';
        $storagePath = 'documents/'.$uuidFilename;
        $content = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";

        Storage::disk('local')->put($storagePath, $content);

        return Document::query()->create([
            'user_id' => $owner->id,
            'title' => $title,
            'original_filename' => $originalName,
            'stored_filename' => $uuidFilename,
            'storage_path' => $storagePath,
            'mime_type' => 'application/pdf',
            'size_bytes' => strlen($content),
        ]);
    }
}
