<?php

namespace App\Support\ApiDocs;

use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\RouteInfo;
use Illuminate\Support\Str;

/**
 * Gives every documented endpoint a one-line summary and a readable group.
 *
 * A summary written in a controller's docblock always wins; this only fills the gaps, from the
 * route's name, so a new endpoint is never published without one.
 */
class DescribeOperation
{
    /** @var array<string, string> Names that do not follow the index/show/store/update/destroy pattern. */
    private const SUMMARIES = [
        'account.update' => 'Update my profile or password',
        'admin.accounting.profit-loss' => 'Profit and loss report',
        'admin.dashboard' => 'Dashboard figures',
        'admin.inventory.index' => 'List stock levels',
        'admin.inventory.update' => 'Update a product\'s stock and availability',
        'admin.orders.status' => 'Move an order to its next status',
        'admin.settings.show' => 'Show store settings',
        'admin.settings.update' => 'Update store settings',
        'admin.system.activity-logs.index' => 'List activity log entries',
        'admin.system.application-logs.index' => 'Read the application log',
        'admin.system.audit-logs.index' => 'List audit trail entries',
        'admin.system.overview' => 'System overview for the last 24 hours',
        'admin.system.request-info' => 'Show how this request reached the app',
        'admin.system.users.index' => 'List accounts',
        'admin.system.users.role' => 'Change an account\'s role',
        'auth.login' => 'Sign in',
        'auth.logout' => 'Sign out',
        'auth.register' => 'Create an account',
        'auth.user' => 'Show the signed-in account',
        'cart.price' => 'Price a cart with server-side totals',
        'config' => 'Store configuration: payment methods, delivery fee, open or closed',
        'delivery-windows.index' => 'List delivery windows',
        'notifications.read' => 'Mark a notification as read',
        'notifications.read-all' => 'Mark every notification as read',
        'notifications.unread-count' => 'Count unread notifications',
        'orders.store' => 'Place an order',
        'payments.initialize' => 'Start or restart a card payment',
        'payments.show' => 'Show a payment',
        'payments.verify' => 'Confirm a payment with Paystack',
    ];

    /** @var array<string, string> */
    private const VERBS = [
        'index' => 'List',
        'show' => 'Show',
        'store' => 'Create',
        'update' => 'Update',
        'destroy' => 'Delete',
    ];

    public function __invoke(Operation $operation, RouteInfo $routeInfo): void
    {
        $name = Str::after((string) $routeInfo->route->getName(), 'api.v1.');

        if (blank($operation->summary ?? null)) {
            $summary = self::SUMMARIES[$name] ?? $this->fromResourceName($name);

            if ($summary !== null) {
                $operation->summary($summary);
            }
        }

        $operation->setTags([$this->group($name)]);
    }

    private function fromResourceName(string $name): ?string
    {
        $segments = explode('.', Str::after($name, 'admin.'));
        $action = array_pop($segments);
        $resource = end($segments);

        if (! isset(self::VERBS[$action]) || $resource === false) {
            return null;
        }

        $noun = str_replace('-', ' ', $action === 'index' ? $resource : Str::singular($resource));

        return self::VERBS[$action].' '.($action === 'index' ? '' : (in_array($noun[0], ['a', 'e', 'i', 'o', 'u'], true) ? 'an ' : 'a ')).$noun;
    }

    private function group(string $name): string
    {
        if (str_starts_with($name, 'admin.system.')) {
            return 'System (super admin)';
        }

        if (str_starts_with($name, 'admin.')) {
            return 'Admin: '.Str::headline(explode('.', $name)[1]);
        }

        return match (explode('.', $name)[0]) {
            'config' => 'Store config',
            'delivery-windows' => 'Delivery windows',
            default => Str::headline(explode('.', $name)[0]),
        };
    }
}
