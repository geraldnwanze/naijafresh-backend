<?php

use App\Enums\ExpenseCategory;
use App\Enums\OrderIssueStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Expense;
use App\Models\Order;
use App\Models\OrderIssue;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\OrderIssueNotification;
use App\Notifications\OrderIssueStaffNotification;
use Illuminate\Support\Facades\Notification;

/** A 1x1 PNG. */
const PHOTO = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

beforeEach(function (): void {
    Notification::fake();

    $this->customer = User::factory()->create();
    $this->admin = User::factory()->admin()->create();
    $this->order = Order::factory()->status(OrderStatus::Delivered)->for($this->customer)->create([
        'delivered_at' => now()->subHour(),
        'total_kobo' => 1_000_000,
    ]);
    [$this->tomatoes, $this->pepper] = OrderItem::factory()->count(2)->for($this->order)
        ->create(['line_total_kobo' => 300_000])->all();
    Payment::factory()->for($this->order)->create(['status' => PaymentStatus::Paid]);
});

/** @param  array<string, mixed>  $overrides */
function reportProblem(array $overrides = [])
{
    return test()->actingAs(test()->customer, 'sanctum')
        ->postJson('/api/v1/orders/'.test()->order->getRouteKey().'/issues', $overrides + [
            'reason' => 'spoiled',
            'description' => 'The tomatoes arrived rotten.',
            'item_ids' => [test()->tomatoes->id],
            'photos' => [PHOTO],
        ]);
}

function settle(OrderIssue $issue, array $data)
{
    return test()->actingAs(test()->admin, 'sanctum')
        ->postJson("/api/v1/admin/issues/{$issue->id}/resolve", $data);
}

describe('reporting a problem', function (): void {
    it('saves the report with its items and photo, and tells both sides', function (): void {
        reportProblem()->assertCreated()->assertJsonPath('data.status', 'open');

        $issue = OrderIssue::sole();
        expect($issue->items->modelKeys())->toBe([$this->tomatoes->id])
            ->and($issue->photos->sole()->dataUrl())->toBe(PHOTO);
        Notification::assertSentTo($this->customer, OrderIssueNotification::class);
        Notification::assertSentTo($this->admin, OrderIssueStaffNotification::class);
    });

    it('closes after 24 hours', function (): void {
        $this->order->update(['delivered_at' => now()->subHours(25)]);

        reportProblem()->assertUnprocessable()->assertJsonValidationErrors('issue');
        expect(OrderIssue::count())->toBe(0);
    });

    it('waits for delivery', function (): void {
        $this->order->update(['status' => OrderStatus::OutForDelivery, 'delivered_at' => null]);

        reportProblem()->assertUnprocessable()->assertJsonValidationErrors('issue');
    });

    it('takes each item only once, and only items from that order', function (): void {
        reportProblem()->assertCreated();

        reportProblem()->assertUnprocessable();
        reportProblem(['item_ids' => [OrderItem::factory()->create()->id]])->assertUnprocessable();
        reportProblem(['item_ids' => [$this->pepper->id]])->assertCreated();
    });

    it('needs a photo except for a missing item', function (): void {
        reportProblem(['photos' => []])->assertJsonValidationErrors('photos');

        reportProblem(['photos' => [], 'reason' => 'missing'])->assertCreated();
    });

    it('rejects a photo that is not really an image', function (): void {
        reportProblem(['photos' => ['data:image/png;base64,'.base64_encode('<?php echo 1;')]])
            ->assertJsonValidationErrors('photos.0');
    });

    it('is only for the customer who placed the order', function (): void {
        $this->customer = User::factory()->create();

        reportProblem()->assertForbidden();
    });

    it('shows on the order what can still be reported', function (): void {
        reportProblem()->assertCreated();

        $this->actingAs($this->customer, 'sanctum')
            ->getJson("/api/v1/orders/{$this->order->getRouteKey()}")
            ->assertOk()
            ->assertJsonPath('data.reportable_item_ids', [$this->pepper->id])
            ->assertJsonPath('data.issues.0.reason_label', 'Spoiled or gone bad')
            ->assertJsonMissingPath('data.issues.0.photos');
    });
});

describe('settling a report', function (): void {
    beforeEach(function (): void {
        reportProblem()->assertCreated();
        $this->issue = OrderIssue::sole();
    });

    it('shows staff the photos and the most that can be refunded', function (): void {
        $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/v1/admin/issues/{$this->issue->id}")
            ->assertOk()
            ->assertJsonPath('data.photos.0', PHOTO)
            ->assertJsonPath('data.max_refund_kobo', 300_000);
    });

    it('records a refund of the item price as an expense', function (): void {
        settle($this->issue, ['outcome' => 'refunded'])->assertOk()->assertJsonPath('data.refund_kobo', 300_000);

        $expense = Expense::sole();
        expect($expense->category)->toBe(ExpenseCategory::Refunds)
            ->and($expense->amount_kobo)->toBe(300_000);
    });

    it('will not refund more than the reported items cost', function (): void {
        settle($this->issue, ['outcome' => 'refunded', 'amount_kobo' => 300_001])->assertUnprocessable();

        expect(Expense::count())->toBe(0)->and($this->issue->refresh()->isOpen())->toBeTrue();
    });

    it('will not refund an unpaid order', function (): void {
        $this->order->payment->update(['status' => PaymentStatus::Pending]);

        settle($this->issue, ['outcome' => 'refunded'])->assertUnprocessable();
    });

    it('can arrange a replacement without booking any money', function (): void {
        settle($this->issue, ['outcome' => 'replaced'])->assertOk();

        expect($this->issue->refresh()->status)->toBe(OrderIssueStatus::Replaced)
            ->and(Expense::count())->toBe(0);
    });

    it('needs a reason to decline', function (): void {
        settle($this->issue, ['outcome' => 'rejected'])->assertJsonValidationErrors('note');
    });

    it('settles only once', function (): void {
        settle($this->issue, ['outcome' => 'refunded'])->assertOk();

        settle($this->issue, ['outcome' => 'refunded'])->assertUnprocessable();
        expect(Expense::count())->toBe(1);
    });

    it('is staff only', function (): void {
        $this->admin = $this->customer;

        settle($this->issue, ['outcome' => 'refunded'])->assertForbidden();
    });
});
