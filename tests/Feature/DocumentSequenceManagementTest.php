<?php

declare(strict_types=1);

use App\Modules\IAM\Models\Role;
use App\Modules\IAM\Models\User;
use App\Modules\Master\Contracts\DocumentSequenceGeneratorInterface;
use App\Modules\Master\Models\DocumentSequence;
use App\Modules\Master\Models\Tenant;
use App\Shared\Support\SchemaTable;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function createDocSeqTestUser(Tenant $tenant, string $roleCode, string $username): User
{
    return TenantContext::run($tenant->id, function () use ($tenant, $roleCode, $username): User {
        $role = Role::query()->firstOrCreate(['code' => $roleCode], ['name' => ucfirst($roleCode)]);
        $user = User::query()->create([
            'username' => $username,
            'name' => ucfirst($username),
            'email' => $username.'@example.test',
            'pin_hash' => bcrypt('123456'),
            'is_active' => true,
        ]);

        $user->roles()->attach($role->id, [
            'id' => (string) Str::uuid(),
            'tenant_id' => $tenant->id,
        ]);

        return $user->load('roles');
    });
}

it('allows admin to create, filter, update with counter guard, and delete unused document sequences with audit trail', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-SEQ-01',
        'name' => 'RS Sequence Demo',
        'subdomain' => 'seq01',
        'is_active' => true,
    ]);
    $admin = createDocSeqTestUser($tenant, 'admin', 'admin.seq01');

    // 1. Create monthly MRN sequence (auto uppercase doc_type)
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.document_sequences.store'), [
            'doc_type' => 'mrn',
            'year' => 2026,
            'month' => 12,
            'prefix' => 'RSU',
            'last_number' => 10,
        ])
        ->assertRedirect(route('admin.master.document_sequences.index'));

    $mrnSeq = TenantContext::run($tenant->id, fn () => DocumentSequence::query()
        ->where('doc_type', 'MRN')
        ->where('year', 2026)
        ->where('month', 12)
        ->firstOrFail());

    expect($mrnSeq->prefix)->toBe('RSU')
        ->and($mrnSeq->last_number)->toBe(10)
        ->and($mrnSeq->previewNextNumber())->toBe('RSU-202612-000011');

    // 2. Duplicate (doc_type, year, month) within same tenant is rejected
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.document_sequences.store'), [
            'doc_type' => 'MRN',
            'year' => 2026,
            'month' => 12,
            'prefix' => 'RM',
            'last_number' => 0,
        ])
        ->assertSessionHasErrors('doc_type');

    // 3. Create yearly unused sequence (month = 0, last_number = 0) and verify filtering
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.document_sequences.store'), [
            'doc_type' => 'PO',
            'year' => 2026,
            'month' => 0,
            'prefix' => 'PO-RSU-',
            'last_number' => 0,
        ])
        ->assertRedirect(route('admin.master.document_sequences.index'));

    $poSeq = TenantContext::run($tenant->id, fn () => DocumentSequence::query()
        ->where('doc_type', 'PO')
        ->where('year', 2026)
        ->where('month', 0)
        ->firstOrFail());

    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.master.document_sequences.index', ['doc_type' => 'PO', 'year' => 2026, 'month' => 0]))
        ->assertOk()
        ->assertSee('PO-RSU-0001')
        ->assertViewHas('sequences', static fn ($rows): bool => $rows->pluck('doc_type')->all() === ['PO']);

    // 4. Counter decrease guard blocks accidental rollback without force_counter_override
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.master.document_sequences.update', $mrnSeq), [
            'doc_type' => 'MRN',
            'year' => 2026,
            'month' => 12,
            'prefix' => 'RSU',
            'last_number' => 5,
        ])
        ->assertSessionHasErrors('last_number');

    expect(TenantContext::run($tenant->id, fn () => DocumentSequence::query()->findOrFail($mrnSeq->id)->last_number))
        ->toBe(10);

    // 5. Updating prefix & decreasing counter WITH explicit force_counter_override succeeds
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.master.document_sequences.update', $mrnSeq), [
            'doc_type' => 'MRN',
            'year' => 2026,
            'month' => 12,
            'prefix' => 'RSUD',
            'last_number' => 5,
            'force_counter_override' => '1',
        ])
        ->assertRedirect(route('admin.master.document_sequences.index'));

    $mrnSeq = TenantContext::run($tenant->id, fn () => DocumentSequence::query()->findOrFail($mrnSeq->id));
    expect($mrnSeq->prefix)->toBe('RSUD')
        ->and($mrnSeq->last_number)->toBe(5);

    // 6. Delete unused sequence (last_number = 0) succeeds
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->delete(route('admin.master.document_sequences.destroy', $poSeq))
        ->assertRedirect(route('admin.master.document_sequences.index'));

    expect(TenantContext::run($tenant->id, fn () => DocumentSequence::query()->whereKey($poSeq->id)->exists()))
        ->toBeFalse();

    // 7. Verify audit trail recorded create, update, and delete events
    $events = DB::table(SchemaTable::name('audit.audit_events'))
        ->where('tenant_id', $tenant->id)
        ->whereIn('event_type', [
            'master.document_sequence.created',
            'master.document_sequence.updated',
            'master.document_sequence.deleted',
        ])
        ->pluck('event_type')
        ->all();

    expect($events)->toContain(
        'master.document_sequence.created',
        'master.document_sequence.updated',
        'master.document_sequence.deleted',
    );
});

it('blocks deletion when sequence has already issued document numbers (ACID hard guard)', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-SEQ-02',
        'name' => 'RS Guard Sequence',
        'subdomain' => 'seq02',
        'is_active' => true,
    ]);
    $admin = createDocSeqTestUser($tenant, 'admin', 'admin.seq02');

    $sequence = TenantContext::run($tenant->id, function (): DocumentSequence {
        /** @var DocumentSequence $seq */
        $seq = DocumentSequence::query()->create([
            'doc_type' => 'INV',
            'year' => 2026,
            'month' => 12,
            'prefix' => 'INV-',
            'last_number' => 25,
        ]);

        return $seq;
    });

    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->delete(route('admin.master.document_sequences.destroy', $sequence))
        ->assertSessionHasErrors('document_sequence');

    expect(TenantContext::run($tenant->id, fn () => DocumentSequence::query()->whereKey($sequence->id)->exists()))
        ->toBeTrue();
});

it('honors admin-configured prefix and starting counter in DocumentSequenceGeneratorInterface', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-SEQ-03',
        'name' => 'RS Generator Sequence',
        'subdomain' => 'seq03',
        'is_active' => true,
    ]);

    TenantContext::run($tenant->id, function (): void {
        DocumentSequence::query()->create([
            'doc_type' => 'MRN',
            'year' => (int) now()->format('Y'),
            'month' => (int) now()->format('n'),
            'prefix' => 'RSK',
            'last_number' => 41,
        ]);

        DocumentSequence::query()->create([
            'doc_type' => 'INV',
            'year' => (int) now()->format('Y'),
            'month' => (int) now()->format('n'),
            'prefix' => 'FKT-2026-',
            'last_number' => 9,
        ]);

        /** @var DocumentSequenceGeneratorInterface $generator */
        $generator = app(DocumentSequenceGeneratorInterface::class);

        $mrnSeq = $generator->nextNumber('MRN', 'RM');
        expect($mrnSeq['prefix'])->toBe('RSK')
            ->and($mrnSeq['number'])->toBe(42);

        $invoiceNo = $generator->next('INV', 'INV-', 4);
        expect($invoiceNo)->toBe('FKT-2026-0010');
    });
});

it('enforces admin role authorization and multi-tenant RLS isolation on document sequences', function (): void {
    $tenantA = Tenant::query()->create([
        'code' => 'RS-SEQ-A',
        'name' => 'RS Sequence A',
        'subdomain' => 'seqa',
        'is_active' => true,
    ]);
    $tenantB = Tenant::query()->create([
        'code' => 'RS-SEQ-B',
        'name' => 'RS Sequence B',
        'subdomain' => 'seqb',
        'is_active' => true,
    ]);

    $adminA = createDocSeqTestUser($tenantA, 'admin', 'admin.seqa');
    $doctorA = createDocSeqTestUser($tenantA, 'dokter', 'dokter.seqa');
    $adminB = createDocSeqTestUser($tenantB, 'admin', 'admin.seqb');

    // Non-admin role is forbidden
    $this->actingAs($doctorA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->get(route('admin.master.document_sequences.index'))
        ->assertForbidden();

    // Tenant A creates sequence
    $this->actingAs($adminA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->post(route('admin.master.document_sequences.store'), [
            'doc_type' => 'RX',
            'year' => 2026,
            'month' => 12,
            'prefix' => 'RX-A-',
            'last_number' => 0,
        ])
        ->assertRedirect(route('admin.master.document_sequences.index'));

    $seqA = TenantContext::run($tenantA->id, fn () => DocumentSequence::query()->where('doc_type', 'RX')->firstOrFail());

    // Tenant B can create identical (doc_type, year, month) independently
    $this->actingAs($adminB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->post(route('admin.master.document_sequences.store'), [
            'doc_type' => 'RX',
            'year' => 2026,
            'month' => 12,
            'prefix' => 'RX-B-',
            'last_number' => 0,
        ])
        ->assertRedirect(route('admin.master.document_sequences.index'));

    // Tenant B cannot see Tenant A's prefix on index
    $this->actingAs($adminB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->get(route('admin.master.document_sequences.index'))
        ->assertOk()
        ->assertSee('RX-B-')
        ->assertDontSee('RX-A-');

    // Tenant B cannot update or delete Tenant A's sequence (isolated by RLS -> 404)
    $this->actingAs($adminB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->put(route('admin.master.document_sequences.update', $seqA), [
            'doc_type' => 'RX',
            'year' => 2026,
            'month' => 12,
            'prefix' => 'HACK-',
            'last_number' => 99,
        ])
        ->assertNotFound();

    $this->actingAs($adminB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->delete(route('admin.master.document_sequences.destroy', $seqA))
        ->assertNotFound();

    expect(TenantContext::run($tenantA->id, fn () => DocumentSequence::query()->findOrFail($seqA->id)->prefix))
        ->toBe('RX-A-');
});
