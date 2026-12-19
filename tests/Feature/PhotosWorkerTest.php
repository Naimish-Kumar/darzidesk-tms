<?php

namespace Tests\Feature;

use App\Models\ClothType;
use App\Models\Media;
use App\Models\Notification;
use App\Models\Order;
use App\Models\PieceRate;
use App\Models\ProductionAssignment;
use App\Models\ProductionStage;
use App\Models\TailorLedger;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Wave2C: private photos on orders / customers and worker (tailor) mode.
 */
class PhotosWorkerTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $otherOwner;
    private $stages;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('private');
        $this->owner = $this->makeUser(['type' => 'owner']);
        $this->owner->forceFill(['parent_id' => $this->owner->id])->save();
        $this->otherOwner = $this->makeUser(['type' => 'owner']);
        $this->otherOwner->forceFill(['parent_id' => $this->otherOwner->id])->save();

        $this->stages = collect(ProductionStage::getDefaultStages())->map(function ($def) {
            $stage = new ProductionStage();
            $stage->forceFill(array_merge($def, ['parent_id' => $this->owner->id]))->save();
            return $stage;
        });
    }

    private function makeUser(array $attributes = []): User
    {
        $user = new User();
        $user->forceFill(array_merge([
            'name' => 'Test User',
            'email' => uniqid('user', true) . '@example.com',
            'password' => Hash::make('correct-password'),
            'type' => 'owner',
            'lang' => 'en',
            'parent_id' => 1,
            'is_active' => 1,
            'email_verified_at' => now(),
        ], $attributes))->save();
        return $user;
    }

    private function makeStaff(User $shop, array $permissions, string $type = 'employee'): User
    {
        $staff = $this->makeUser(['type' => $type, 'parent_id' => $shop->id, 'name' => ucfirst($type) . ' Staff']);
        $role = new Role();
        $role->forceFill(['name' => $type . '-' . uniqid(), 'guard_name' => 'web', 'parent_id' => $shop->id])->save();
        foreach ($permissions as $name) {
            $role->givePermissionTo(Permission::findOrCreate($name, 'web'));
        }
        $staff->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $staff->fresh();
    }

    private function actAs(User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($user);
    }

    private function makeClothType(User $shop): ClothType
    {
        $clothType = new ClothType();
        $clothType->forceFill(['title' => 'Kurta', 'gender' => 'Male', 'amount' => 500, 'parent_id' => $shop->id])->save();
        return $clothType;
    }

    private function makeOrder(User $shop, array $attributes = []): Order
    {
        $customer = $this->makeUser(['type' => 'customer', 'parent_id' => $shop->id, 'name' => 'Ramesh Kumar', 'phone_number' => '9876543210']);
        $order = new Order();
        $order->forceFill(array_merge([
            'order_id' => random_int(1, 99999),
            'customer_id' => $customer->id,
            'order_date' => now()->toDateString(),
            'deadline_date' => now()->addDays(3)->toDateString(),
            'quantity' => 1,
            'cloth_type' => $this->makeClothType($shop)->id,
            'status' => 'pending',
            'measurement' => [['type' => 'Chest', 'measurement' => '40', 'unit' => 'inch']],
            'parent_id' => $shop->id,
        ], $attributes))->save();
        return $order;
    }

    private function stage(string $slug): ProductionStage
    {
        return $this->stages->firstWhere('slug', $slug);
    }

    private function assign(Order $order, User $worker, ?ProductionStage $stage = null, float $pay = 0): ProductionAssignment
    {
        $a = new ProductionAssignment();
        $a->forceFill([
            'order_id' => $order->id,
            'worker_id' => $worker->id,
            'stage_id' => $stage ? $stage->id : null,
            'piece_rate_pay' => $pay,
            'status' => 'pending',
            'notes' => 'Double stitch the collar',
            'assigned_at' => now(),
            'parent_id' => $order->parent_id,
        ])->save();
        return $a;
    }

    // ---------------------------------------------------------------- photos

    public function test_upload_stores_on_private_disk_and_returns_signed_urls(): void
    {
        $order = $this->makeOrder($this->owner);
        $this->actAs($this->owner);

        $res = $this->post("/api/orders/{$order->id}/photos", [
            'photo' => UploadedFile::fake()->image('fabric.jpg', 2400, 1200),
            'kind' => 'fabric',
            'caption' => 'Blue silk',
        ], ['Accept' => 'application/json'])->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.kind', 'fabric')
            ->assertJsonPath('data.0.caption', 'Blue silk')
            ->assertJsonPath('data.0.attachable_type', 'order')
            ->assertJsonPath('count', 1);

        $media = Media::firstOrFail();
        $this->assertSame('private', $media->disk);
        Storage::disk('private')->assertExists($media->path);
        Storage::disk('private')->assertExists($media->thumb_path);
        $this->assertSame(1600, $media->width);
        $this->assertSame(800, $media->height);
        $this->assertFalse(Storage::disk('public')->exists($media->path));

        $url = $res->json('data.0.url');
        $thumbUrl = $res->json('data.0.thumb_url');
        $this->assertStringContainsString('signature=', $url);
        $this->assertStringContainsString('expires=', $url);
        $this->assertStringContainsString("/media/{$media->id}/thumb", $thumbUrl);

        $this->app['auth']->forgetGuards();
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get($thumbUrl)->assertOk();

        // Multiple upload + listing + order detail summary.
        $this->actAs($this->owner);
        $this->post("/api/orders/{$order->id}/photos", [
            'photos' => [UploadedFile::fake()->image('a.png', 300, 300), UploadedFile::fake()->image('b.webp', 300, 300)],
        ], ['Accept' => 'application/json'])->assertStatus(201)->assertJsonCount(2, 'data')->assertJsonPath('data.0.kind', 'reference');

        $this->getJson("/api/orders/{$order->id}/photos")->assertOk()->assertJsonCount(3, 'data')->assertJsonPath('count', 3);
        $this->getJson("/api/orders/{$order->id}")->assertOk()
            ->assertJsonPath('data.photos_count', 3)
            ->assertJsonPath('data.customer', 'Ramesh Kumar');
        $this->assertNotNull($this->getJson("/api/orders/{$order->id}")->json('data.first_photo_thumb_url'));

        // Customer profile photos.
        $this->post("/api/customers/{$order->customer_id}/photos", [
            'photo' => UploadedFile::fake()->image('c.jpg', 200, 200),
        ], ['Accept' => 'application/json'])->assertStatus(201)->assertJsonPath('data.0.kind', 'customer');
        $this->getJson("/api/customers/{$order->customer_id}/photos")->assertOk()->assertJsonCount(1, 'data');

        // Measurement photos; deleting the measurement removes them.
        $measurement = new \App\Models\Measurement();
        $measurement->forceFill(['measurement_id' => 1, 'customer' => $order->customer_id, 'cloth_type' => $order->cloth_type, 'parent_id' => $this->owner->id])->save();
        $this->post("/api/measurements/{$measurement->id}/photos", [
            'photo' => UploadedFile::fake()->image('m.jpg', 200, 200),
        ], ['Accept' => 'application/json'])->assertStatus(201)->assertJsonPath('data.0.kind', 'measurement');
        $mPath = Media::where('attachable_type', \App\Models\Measurement::class)->firstOrFail()->path;
        $this->getJson("/api/measurements/{$measurement->id}/photos")->assertOk()->assertJsonCount(1, 'data');
        $this->deleteJson("/api/measurements/{$measurement->id}")->assertOk();
        Storage::disk('private')->assertMissing($mPath);
        $this->assertSame(0, Media::where('attachable_type', \App\Models\Measurement::class)->count());
    }

    public function test_unsigned_or_tampered_media_url_is_forbidden(): void
    {
        $order = $this->makeOrder($this->owner);
        $this->actAs($this->owner);
        $url = $this->post("/api/orders/{$order->id}/photos", [
            'photo' => UploadedFile::fake()->image('x.jpg', 100, 100),
        ], ['Accept' => 'application/json'])->assertStatus(201)->json('data.0.url');
        $id = Media::firstOrFail()->id;

        // A second photo, to try reusing the first one's signature.
        $this->post("/api/orders/{$order->id}/photos", [
            'photo' => UploadedFile::fake()->image('y.jpg', 100, 100),
        ], ['Accept' => 'application/json'])->assertStatus(201);
        $otherId = Media::orderByDesc('id')->firstOrFail()->id;

        $this->app['auth']->forgetGuards();
        $this->get("/media/{$id}")->assertStatus(403);
        $this->get("/media/{$id}/thumb")->assertStatus(403);
        $this->get(preg_replace('/signature=([0-9a-f])/', 'signature=0$1', $url))->assertStatus(403);
        $this->get(str_replace("/media/{$id}?", "/media/{$otherId}?", $url))->assertStatus(403);
        $this->get(preg_replace('/expires=\d+/', 'expires=' . (time() + 99999), $url))->assertStatus(403);
        $this->get($url)->assertOk();

        // Expired links stop working.
        $this->travel(61)->minutes();
        $this->get($url)->assertStatus(403);
    }

    public function test_cross_shop_photo_access_is_not_found(): void
    {
        $order = $this->makeOrder($this->owner);
        $this->actAs($this->owner);
        $this->post("/api/orders/{$order->id}/photos", [
            'photo' => UploadedFile::fake()->image('x.jpg', 100, 100),
        ], ['Accept' => 'application/json'])->assertStatus(201);
        $media = Media::firstOrFail();

        $this->actAs($this->otherOwner);
        $this->post("/api/orders/{$order->id}/photos", [
            'photo' => UploadedFile::fake()->image('x.jpg', 100, 100),
        ], ['Accept' => 'application/json'])->assertStatus(404);
        $this->getJson("/api/orders/{$order->id}/photos")->assertStatus(404);
        $this->getJson("/api/customers/{$order->customer_id}/photos")->assertStatus(404);
        $this->deleteJson("/api/photos/{$media->id}")->assertStatus(404);
        $this->assertSame(1, Media::count());
    }

    public function test_photo_type_size_and_permission_validation(): void
    {
        $order = $this->makeOrder($this->owner);
        $this->actAs($this->owner);

        $this->post("/api/orders/{$order->id}/photos", [
            'photo' => UploadedFile::fake()->create('doc.pdf', 20, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('photo');
        $this->post("/api/orders/{$order->id}/photos", [
            'photo' => UploadedFile::fake()->image('big.jpg', 100, 100)->size(9000),
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('photo');
        $this->post("/api/orders/{$order->id}/photos", [
            'photo' => UploadedFile::fake()->image('ok.jpg', 100, 100),
            'kind' => 'selfie',
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('kind');
        $this->assertSame(0, Media::count());

        // Staff who can only view orders cannot upload or delete.
        $this->post("/api/orders/{$order->id}/photos", ['photo' => UploadedFile::fake()->image('ok.jpg', 50, 50)], ['Accept' => 'application/json'])->assertStatus(201);
        $media = Media::firstOrFail();
        $viewer = $this->makeStaff($this->owner, ['manage order', 'show order'], 'staff');
        $this->actAs($viewer);
        $this->getJson("/api/orders/{$order->id}/photos")->assertOk();
        $this->post("/api/orders/{$order->id}/photos", ['photo' => UploadedFile::fake()->image('ok.jpg', 50, 50)], ['Accept' => 'application/json'])->assertStatus(403);
        $this->deleteJson("/api/photos/{$media->id}")->assertStatus(403);

        // An unassigned worker cannot see order photos; the assigned one may add finished/fitting only.
        $worker = $this->makeStaff($this->owner, []);
        $this->actAs($worker);
        $this->getJson("/api/orders/{$order->id}/photos")->assertStatus(403);
        $this->assign($order, $worker, $this->stage('cutting'));
        $this->getJson("/api/orders/{$order->id}/photos")->assertOk();
        $this->post("/api/orders/{$order->id}/photos", ['photo' => UploadedFile::fake()->image('ok.jpg', 50, 50)], ['Accept' => 'application/json'])->assertStatus(403);
        $this->post("/api/orders/{$order->id}/photos", ['photo' => UploadedFile::fake()->image('ok.jpg', 50, 50), 'kind' => 'finished'], ['Accept' => 'application/json'])->assertStatus(201);

        // Owner deletes: record and files are removed.
        $this->actAs($this->owner);
        $this->deleteJson("/api/photos/{$media->id}")->assertOk();
        Storage::disk('private')->assertMissing($media->path);
        $this->assertNull(Media::find($media->id));
    }

    public function test_photo_limit_per_item(): void
    {
        $order = $this->makeOrder($this->owner);
        for ($i = 0; $i < Media::MAX_PER_ITEM; $i++) {
            Media::create([
                'parent_id' => $this->owner->id, 'attachable_type' => Order::class, 'attachable_id' => $order->id,
                'kind' => 'reference', 'disk' => 'private', 'path' => "media/x/{$i}.jpg",
            ]);
        }
        $this->actAs($this->owner);
        $this->post("/api/orders/{$order->id}/photos", ['photo' => UploadedFile::fake()->image('ok.jpg', 50, 50)], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('code', 'photo_limit');
    }

    public function test_deleting_an_order_deletes_its_media_files(): void
    {
        $order = $this->makeOrder($this->owner);
        $this->actAs($this->owner);
        $this->post("/api/orders/{$order->id}/photos", ['photo' => UploadedFile::fake()->image('ok.jpg', 50, 50)], ['Accept' => 'application/json'])->assertStatus(201);
        $this->post("/api/customers/{$order->customer_id}/photos", ['photo' => UploadedFile::fake()->image('ok.jpg', 50, 50)], ['Accept' => 'application/json'])->assertStatus(201);
        $orderMedia = Media::where('attachable_type', Order::class)->firstOrFail();
        $customerMedia = Media::where('attachable_type', User::class)->firstOrFail();

        $this->deleteJson("/api/orders/{$order->id}")->assertOk();
        $this->assertNull(Media::find($orderMedia->id));
        Storage::disk('private')->assertMissing($orderMedia->path);
        Storage::disk('private')->assertMissing($orderMedia->thumb_path);

        $this->deleteJson("/api/customers/{$order->customer_id}")->assertOk();
        $this->assertNull(Media::find($customerMedia->id));
        Storage::disk('private')->assertMissing($customerMedia->path);
    }

    // ---------------------------------------------------------------- worker mode

    public function test_worker_sees_only_own_tasks_without_customer_phone(): void
    {
        $worker = $this->makeStaff($this->owner, []);
        $otherWorker = $this->makeStaff($this->owner, []);
        $order = $this->makeOrder($this->owner, ['production_stage_id' => $this->stage('cutting')->id]);
        $mine = $this->assign($order, $worker, $this->stage('cutting'));
        $this->assign($this->makeOrder($this->owner), $otherWorker);
        $this->assign($this->makeOrder($this->otherOwner), $this->makeStaff($this->otherOwner, []));

        $this->actAs($worker);
        $res = $this->getJson('/api/worker/tasks')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $mine->id)
            ->assertJsonPath('data.0.order_number', $order->order_id)
            ->assertJsonPath('data.0.customer_first_name', 'Ramesh')
            ->assertJsonPath('data.0.cloth_type', 'Kurta')
            ->assertJsonPath('data.0.stage.name', 'Cutting')
            ->assertJsonPath('data.0.instructions', 'Double stitch the collar')
            ->assertJsonPath('data.0.measurements.0.name', 'Chest')
            ->assertJsonPath('data.0.status', 'pending')
            ->assertJsonPath('counts.pending', 1);
        $this->assertStringNotContainsString('9876543210', $res->getContent());
        $this->assertStringNotContainsString('Kumar', $res->getContent());

        $this->getJson('/api/worker/tasks?status=done')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/worker/tasks?status=pending&page=1&per_page=10')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/worker/tasks?status=bogus')->assertStatus(422);

        // is_worker flag for the app.
        $this->getJson('/api/profile')->assertOk()->assertJsonPath('data.is_worker', true);
        $this->getJson('/api/user')->assertOk()->assertJsonPath('is_worker', true);
        $this->actAs($this->owner);
        $this->getJson('/api/profile')->assertOk()->assertJsonPath('data.is_worker', false);
        $this->actAs($this->makeStaff($this->owner, ['manage order'], 'manager'));
        $this->getJson('/api/profile')->assertOk()->assertJsonPath('data.is_worker', false);
    }

    public function test_completing_a_task_advances_stage_records_earning_and_attaches_photo(): void
    {
        $worker = $this->makeStaff($this->owner, []);
        $order = $this->makeOrder($this->owner, ['production_stage_id' => $this->stage('cutting')->id, 'quantity' => 2]);
        $rate = new PieceRate();
        $rate->forceFill(['parent_id' => $this->owner->id, 'cloth_type_id' => $order->cloth_type, 'stage_id' => null, 'rate' => 150])->save();
        $generic = new PieceRate();
        $generic->forceFill(['parent_id' => $this->owner->id, 'cloth_type_id' => null, 'stage_id' => null, 'rate' => 50])->save();
        $assignment = $this->assign($order, $worker, $this->stage('cutting'));

        $this->actAs($worker);
        $this->post("/api/worker/tasks/{$assignment->id}/complete", [
            'photo' => UploadedFile::fake()->image('done.jpg', 400, 400),
            'note' => 'All done',
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('already_completed', false)
            ->assertJsonPath('data.status', 'done')
            ->assertJsonPath('earning.amount', 300)
            ->assertJsonPath('order_stage.name', 'Stitching / Embroidery')
            ->assertJsonPath('photo.kind', 'finished')
            ->assertJsonPath('data.photos_count', 1);

        $order->refresh();
        $assignment->refresh();
        $this->assertSame($this->stage('stitching-embroidery')->id, (int) $order->production_stage_id);
        $this->assertSame('in_progress', $order->status);
        $this->assertSame('completed', $assignment->status);
        $this->assertEquals(300, (float) $assignment->piece_rate_pay);
        $this->assertStringContainsString('All done', $assignment->notes);
        $this->assertSame(1, TailorLedger::where('type', 'earning')->where('reference_id', $assignment->id)->count());
        $this->assertSame(1, Media::where('attachable_type', Order::class)->where('kind', 'finished')->count());
        $this->assertTrue(Notification::where('user_id', $this->owner->id)->where('type', 'production_task_completed')->exists());

        // Repeat: nothing changes.
        $this->post("/api/worker/tasks/{$assignment->id}/complete", [
            'photo' => UploadedFile::fake()->image('done.jpg', 400, 400),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('already_completed', true);
        $this->assertSame(1, TailorLedger::where('type', 'earning')->where('reference_id', $assignment->id)->count());
        $this->assertSame(1, Media::count());
        $this->assertSame($this->stage('stitching-embroidery')->id, (int) $order->fresh()->production_stage_id);
        $this->getJson('/api/worker/tasks?status=done')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_another_worker_cannot_complete_the_task(): void
    {
        $worker = $this->makeStaff($this->owner, []);
        $intruder = $this->makeStaff($this->owner, []);
        $order = $this->makeOrder($this->owner, ['production_stage_id' => $this->stage('cutting')->id]);
        $assignment = $this->assign($order, $worker, $this->stage('cutting'), 80);

        $this->actAs($intruder);
        $this->postJson("/api/worker/tasks/{$assignment->id}/complete")->assertStatus(404);
        $this->actAs($this->otherOwner);
        $this->postJson("/api/worker/tasks/{$assignment->id}/complete")->assertStatus(404);
        $this->assertSame('pending', $assignment->fresh()->status);
        $this->assertSame(0, TailorLedger::count());

        // A user with "edit order" may complete it on the worker's behalf; the pay preset on the assignment is kept.
        $this->actAs($this->makeStaff($this->owner, ['edit order'], 'staff'));
        $this->postJson("/api/worker/tasks/{$assignment->id}/complete")->assertOk()->assertJsonPath('earning.amount', 80);
        $this->assertSame($worker->id, (int) TailorLedger::firstOrFail()->tailor_id);
    }

    public function test_earnings_summary_with_advance(): void
    {
        $worker = $this->makeStaff($this->owner, []);
        $otherWorker = $this->makeStaff($this->owner, []);
        $a1 = $this->assign($this->makeOrder($this->owner, ['production_stage_id' => $this->stage('cutting')->id]), $worker, $this->stage('cutting'), 250);
        $a2 = $this->assign($this->makeOrder($this->owner), $worker, null, 120.50);
        $this->assign($this->makeOrder($this->owner), $worker, null, 999); // still pending: not earned

        $this->actAs($worker);
        $this->postJson("/api/worker/tasks/{$a1->id}/complete")->assertOk();
        $this->postJson("/api/worker/tasks/{$a2->id}/complete")->assertOk();

        $this->actAs($this->owner);
        $this->postJson('/api/tailor-ledger/advance', ['tailor_id' => $worker->id, 'amount' => 100, 'notes' => 'Diwali'])->assertOk();
        $this->postJson('/api/tailor-ledger/settle', ['tailor_id' => $worker->id, 'amount' => 50])->assertOk();

        $month = now()->format('Y-m');
        $this->actAs($worker);
        $this->getJson("/api/worker/earnings?month={$month}")->assertOk()
            ->assertJsonPath('data.worker_id', $worker->id)
            ->assertJsonPath('data.tasks_completed', 2)
            ->assertJsonPath('data.earnings', 370.5)
            ->assertJsonPath('data.advances', 100)
            ->assertJsonPath('data.settlements', 50)
            ->assertJsonPath('data.month_net', 220.5)
            ->assertJsonPath('data.balance', 220.5)
            ->assertJsonPath('data.advance_entries.0.notes', 'Diwali')
            ->assertJsonCount(2, 'data.entries');

        // Another month is empty but the running balance carries.
        $this->getJson('/api/worker/earnings?month=' . now()->subMonths(2)->format('Y-m'))->assertOk()
            ->assertJsonPath('data.earnings', 0)
            ->assertJsonPath('data.balance', 220.5);
        $this->getJson('/api/worker/earnings?month=2026-13')->assertStatus(422);

        // Workers cannot read someone else's earnings; the owner can, but only within the shop.
        $this->getJson("/api/worker/earnings?worker_id={$otherWorker->id}")->assertStatus(403);
        $this->actAs($this->owner);
        $this->getJson("/api/worker/earnings?worker_id={$worker->id}")->assertOk()->assertJsonPath('data.balance', 220.5);
        $this->actAs($this->otherOwner);
        $this->getJson("/api/worker/earnings?worker_id={$worker->id}")->assertStatus(404);
    }

    public function test_piece_rate_crud_permissions(): void
    {
        $clothType = $this->makeClothType($this->owner);
        $foreignCloth = $this->makeClothType($this->otherOwner);

        $this->actAs($this->makeStaff($this->owner, ['manage order']));
        $this->getJson('/api/piece-rates')->assertStatus(403);
        $this->postJson('/api/piece-rates', ['rate' => 10])->assertStatus(403);

        $this->actAs($this->owner);
        $id = $this->postJson('/api/piece-rates', ['cloth_type_id' => $clothType->id, 'stage_id' => $this->stage('cutting')->id, 'rate' => 45.5])
            ->assertStatus(201)->assertJsonPath('data.rate', 45.5)->assertJsonPath('data.stage_name', 'Cutting')->json('data.id');
        $this->postJson('/api/piece-rates', ['cloth_type_id' => $clothType->id, 'stage_id' => $this->stage('cutting')->id, 'rate' => 50])->assertStatus(422);
        $this->postJson('/api/piece-rates', ['cloth_type_id' => $foreignCloth->id, 'rate' => 50])->assertStatus(422);
        $this->postJson('/api/piece-rates', ['rate' => -1])->assertStatus(422);
        $this->putJson("/api/piece-rates/{$id}", ['cloth_type_id' => $clothType->id, 'stage_id' => $this->stage('cutting')->id, 'rate' => 60])
            ->assertOk()->assertJsonPath('data.rate', 60);
        $this->getJson('/api/piece-rates')->assertOk()->assertJsonCount(1, 'data');

        // Managers and "manage user" staff may manage the card.
        $this->actAs($this->makeStaff($this->owner, [], 'manager'));
        $this->getJson('/api/piece-rates')->assertOk()->assertJsonCount(1, 'data');
        $this->actAs($this->makeStaff($this->owner, ['manage user'], 'staff'));
        $this->postJson('/api/piece-rates', ['rate' => 20])->assertStatus(201)->assertJsonPath('data.cloth_type_id', null);

        // Other shops cannot see or touch it.
        $this->actAs($this->otherOwner);
        $this->getJson('/api/piece-rates')->assertOk()->assertJsonCount(0, 'data');
        $this->putJson("/api/piece-rates/{$id}", ['rate' => 1])->assertStatus(404);
        $this->deleteJson("/api/piece-rates/{$id}")->assertStatus(404);

        $this->actAs($this->owner);
        $this->deleteJson("/api/piece-rates/{$id}")->assertOk();
        $this->assertSame(1, PieceRate::count());
    }
    // ---------------------------------------------------------------- web gallery

    public function test_web_gallery_upload_show_and_delete(): void
    {
        $this->seed(\Database\Seeders\DefaultDataUsersTableSeeder::class);
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $owner = User::where('email', 'owner@gmail.com')->firstOrFail();
        $order = $this->makeOrder($owner);

        $this->actingAs($owner);
        $this->post("/media-upload/order/{$order->id}", [
            'photos' => [UploadedFile::fake()->image('w.jpg', 120, 120)],
            'kind' => 'fabric',
            'caption' => 'Web upload',
        ])->assertRedirect()->assertSessionHas('success');
        $media = Media::firstOrFail();
        $this->assertSame('fabric', $media->kind);

        $this->get(route('order.show', encrypt($order->id)))->assertOk()
            ->assertSee('Web upload')
            ->assertSee('/media/' . $media->id . '/thumb?', false);
        $this->get('/customer-directory/' . $order->customer_id)->assertOk()->assertSee(__('No photos yet.'));

        // Another shop cannot upload to or delete this shop's items.
        $this->actingAs($this->otherOwner);
        $this->post("/media-upload/order/{$order->id}", ['photos' => [UploadedFile::fake()->image('w.jpg', 50, 50)]])->assertNotFound();
        $this->delete("/media-upload/{$media->id}")->assertNotFound();

        $this->actingAs($owner);
        $this->delete("/media-upload/{$media->id}")->assertRedirect();
        $this->assertNull(Media::find($media->id));
    }
}
