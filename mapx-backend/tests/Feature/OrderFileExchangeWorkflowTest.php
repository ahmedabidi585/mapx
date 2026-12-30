<?php

namespace Tests\Feature;

use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Notifications\OrderFileReady;
use App\Notifications\OrderMessageReceived;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesMapXData;
use Tests\TestCase;

class OrderFileExchangeWorkflowTest extends TestCase
{
    use CreatesMapXData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('order_files');
        config(['files.disk' => 'order_files']);
    }

    public function test_public_homepage_catalog_and_contact_endpoints_work_without_auth(): void
    {
        $service = $this->makeService(['name' => 'Stage 1', 'token_price' => 20]);
        $package = $this->makePackage(['name' => 'Pro', 'token_amount' => 200, 'bonus_tokens' => 40, 'price' => 200]);

        $this->getJson('/api/v1/public/services')
            ->assertOk()
            ->assertJsonFragment(['name' => $service->name, 'token_price' => 20]);

        $this->getJson('/api/v1/public/token-packages')
            ->assertOk()
            ->assertJsonFragment(['name' => $package->name, 'total_tokens' => 240]);

        $this->getJson('/api/v1/public/file-config')
            ->assertOk()
            ->assertJsonStructure(['data' => ['max_size_kb', 'max_size_bytes', 'allowed_extensions', 'signed_url_ttl_minutes']]);

        $this->postJson('/api/v1/public/contact', [
            'name' => 'Tunis Workshop',
            'email' => 'contact@workshop.tn',
            'subject' => 'Custom ECU inquiry',
            'message' => 'We would like to discuss monthly ECU file volumes.',
        ])->assertOk();

        $this->assertDatabaseHas('audit_logs', ['action' => 'public.contact_submitted']);
    }

    public function test_full_end_to_end_ecu_file_exchange_delivery_and_messaging_workflow(): void
    {
        Notification::fake();

        $admin = $this->makeAdmin();
        $tech = $this->makeTechnician(true);
        $customer = $this->makeCustomer();
        $otherCustomer = $this->makeCustomer();
        $service = $this->makeService(['name' => 'Stage 1', 'token_price' => 20]);

        // Step 1: Customer has tokens (purchase credited via wallet helper).
        $this->credit($customer, 100);

        // Step 2: Customer creates order WITH original ECU file upload (single atomic request).
        $originalFile = UploadedFile::fake()->create('golf7_edc17c64_ori.bin', 2048, 'application/octet-stream');
        $idemKey = 'e2e-order-'.Str::uuid();

        $createRes = $this->actingAs($customer, 'sanctum')->post('/api/v1/orders', [
            'service_id' => $service->id,
            'vehicle_info' => 'VW Golf 7 GTD 2.0 TDI',
            'ecu_type' => 'Bosch EDC17C64',
            'notes' => 'Stock hardware, please optimize torque curve.',
            'idempotency_key' => $idemKey,
            'original_file' => $originalFile,
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.status', OrderStatus::PENDING->value)
            ->assertJsonPath('data.payment_status', OrderPaymentStatus::RESERVED->value)
            ->assertJsonPath('data.has_original_file', true)
            ->assertJsonPath('data.original_filename', 'golf7_edc17c64_ori.bin')
            ->assertJsonPath('data.ecu_type', 'Bosch EDC17C64');

        $orderId = (int) $createRes->json('data.id');
        $order = Order::query()->findOrFail($orderId);
        $originalPath = $order->file_path;

        $this->assertNotNull($originalPath);
        Storage::disk('order_files')->assertExists($originalPath);
        $this->assertSame(80, $customer->wallet->fresh()->balance);
        $this->assertSame(20, $customer->wallet->fresh()->reserved_balance);

        // Duplicate submission with same idempotency_key must NOT duplicate order or token reservation.
        $this->actingAs($customer, 'sanctum')->post('/api/v1/orders', [
            'service_id' => $service->id,
            'vehicle_info' => 'VW Golf 7 GTD 2.0 TDI',
            'ecu_type' => 'Bosch EDC17C64',
            'idempotency_key' => $idemKey,
            'original_file' => UploadedFile::fake()->create('retry.bin', 512),
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.id', $orderId);

        $this->assertSame(1, Order::query()->count());
        $this->assertSame(80, $customer->wallet->fresh()->balance);
        $this->assertSame(20, $customer->wallet->fresh()->reserved_balance);
        $this->assertSame($originalPath, $order->fresh()->file_path);

        // Another customer CANNOT view, download, or message on this order.
        $this->actingAs($otherCustomer, 'sanctum')->getJson("/api/v1/orders/{$orderId}")->assertForbidden();
        $this->actingAs($otherCustomer, 'sanctum')->get("/api/v1/orders/{$orderId}/files/original")->assertForbidden();
        $this->actingAs($otherCustomer, 'sanctum')->postJson("/api/v1/orders/{$orderId}/messages", ['message' => 'Sneaky'])->assertForbidden();

        // Step 3: Admin sees technicians dropdown, assigns technician, updates status, saves technical notes.
        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/admin/technicians')
            ->assertOk()
            ->assertJsonFragment(['id' => $tech->id]);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/orders/{$orderId}/assign", ['technician_id' => $tech->id])
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::ASSIGNED->value);

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/orders/{$orderId}/status", ['status' => 'PROCESSING'])
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::PROCESSING->value);

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/orders/{$orderId}/notes", ['technical_notes' => 'Internal checksum verified in WinOLS.'])
            ->assertOk();

        // Customer must NOT see internal technical notes.
        $this->actingAs($customer, 'sanctum')
            ->getJson("/api/v1/orders/{$orderId}")
            ->assertOk()
            ->assertJsonMissingPath('data.technical_notes');

        // Step 4: Admin downloads original ECU file (logged in audit_logs).
        $this->actingAs($admin, 'sanctum')
            ->get("/api/v1/orders/{$orderId}/files/original")
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'order.original_file_downloaded',
            'subject_type' => 'order',
            'subject_id' => $orderId,
            'actor_id' => $admin->id,
        ]);

        // Step 5: Messaging between admin and customer.
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/orders/{$orderId}/messages", ['message' => 'Please confirm if DPF is stock.'])
            ->assertCreated();

        $this->actingAs($customer, 'sanctum')
            ->postJson("/api/v1/orders/{$orderId}/messages", ['message' => 'Yes, DPF and EGR are completely stock.'])
            ->assertCreated();

        Notification::assertSentTo($customer, OrderMessageReceived::class);
        Notification::assertSentTo($admin, OrderMessageReceived::class);

        // Step 6: Delivery confirmation MUST fail if no processed result file exists.
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/orders/{$orderId}/deliver", ['completion_notes' => 'Done!'])
            ->assertStatus(422);

        // Step 7: Admin uploads processed result file & confirms delivery.
        $resultFile = UploadedFile::fake()->create('golf7_edc17c64_stage1.bin', 2048, 'application/octet-stream');
        $this->actingAs($admin, 'sanctum')->post("/api/v1/orders/{$orderId}/files/result", [
            'result_file' => $resultFile,
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.has_result_file', true)
            ->assertJsonPath('data.result_filename', 'golf7_edc17c64_stage1.bin');

        $this->actingAs($admin, 'sanctum')->postJson("/api/v1/orders/{$orderId}/deliver", [
            'completion_notes' => 'Stage 1 calibration completed. Checksum corrected.',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::COMPLETED->value)
            ->assertJsonPath('data.payment_status', OrderPaymentStatus::DEBITED->value)
            ->assertJsonPath('data.completion_notes', 'Stage 1 calibration completed. Checksum corrected.');

        // Verify original file is STILL preserved!
        $order->refresh();
        $this->assertSame($originalPath, $order->file_path);
        Storage::disk('order_files')->assertExists($originalPath);
        Storage::disk('order_files')->assertExists($order->result_file_path);

        // Verify tokens finalized permanently.
        $wallet = $customer->wallet->fresh();
        $this->assertSame(80, $wallet->balance);
        $this->assertSame(0, $wallet->reserved_balance);
        $this->assertSame(20, $wallet->total_spent);

        // Verify customer received OrderFileReady notification (mail + database).
        Notification::assertSentTo($customer, OrderFileReady::class);

        // Step 8: Customer downloads processed result file & temporary signed URL works.
        $this->actingAs($customer, 'sanctum')
            ->get("/api/v1/orders/{$orderId}/files/result")
            ->assertOk();

        $signedUrl = $this->actingAs($customer, 'sanctum')
            ->getJson("/api/v1/orders/{$orderId}/files/result/signed-url")
            ->assertOk()
            ->json('url');

        $this->get($signedUrl)->assertOk();

        // Another customer still cannot access the result file.
        $this->actingAs($otherCustomer, 'sanctum')
            ->get("/api/v1/orders/{$orderId}/files/result")
            ->assertForbidden();

        // Verify upload and download audit logs exist.
        $this->assertDatabaseHas('audit_logs', ['action' => 'order.original_file_uploaded', 'subject_id' => $orderId]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'order.result_file_uploaded', 'subject_id' => $orderId]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'order.delivered', 'subject_id' => $orderId]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'order.result_file_downloaded', 'subject_id' => $orderId]);
    }

    public function test_invalid_file_extension_is_rejected_without_creating_order_or_reserving_tokens(): void
    {
        $customer = $this->makeCustomer();
        $service = $this->makeService(['token_price' => 20]);
        $this->credit($customer, 100);

        $badFile = UploadedFile::fake()->create('malware.exe', 128, 'application/octet-stream');

        $this->actingAs($customer, 'sanctum')->post('/api/v1/orders', [
            'service_id' => $service->id,
            'vehicle_info' => 'Test Car',
            'original_file' => $badFile,
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['original_file']);

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(100, $customer->wallet->fresh()->balance);
        $this->assertSame(0, $customer->wallet->fresh()->reserved_balance);
    }

    public function test_original_file_cannot_be_silently_overwritten(): void
    {
        $customer = $this->makeCustomer();
        $service = $this->makeService(['token_price' => 20]);
        $this->credit($customer, 100);

        $createRes = $this->actingAs($customer, 'sanctum')->post('/api/v1/orders', [
            'service_id' => $service->id,
            'original_file' => UploadedFile::fake()->create('first.bin', 256),
        ], ['Accept' => 'application/json'])->assertCreated();

        $orderId = (int) $createRes->json('data.id');

        $this->actingAs($customer, 'sanctum')->post("/api/v1/orders/{$orderId}/files/original", [
            'original_file' => UploadedFile::fake()->create('second.bin', 256),
        ], ['Accept' => 'application/json'])->assertStatus(409);
    }
}
