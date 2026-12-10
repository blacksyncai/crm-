<?php

namespace Webkul\Workspace\Services;

use Webkul\User\Repositories\RoleRepository;

class TeamRoles
{
    public static function definitions(): array
    {
        $read = ['dashboard', 'workspace', 'leads', 'leads.view', 'contacts', 'contacts.persons', 'contacts.persons.view', 'contacts.organizations', 'activities', 'quotes', 'quotes.print', 'products', 'products.view'];
        $sales = array_merge($read, ['workspace.edit', 'workspace.smart_views', 'leads.create', 'leads.create.quick-create', 'leads.edit', 'contacts.persons.create', 'contacts.persons.create.quick-create', 'contacts.persons.edit', 'contacts.organizations.create', 'contacts.organizations.create.quick-create', 'contacts.organizations.edit', 'activities.create', 'activities.edit', 'quotes.create', 'quotes.create.quick-create', 'quotes.edit', 'quotes.mail']);

        return [
            'Manager' => ['description' => 'Manage sales work and invite or manage teammates within your permission level. Cannot change authentication or system settings.', 'permissions' => array_merge($sales, ['workspace.team'])],
            'Sales Rep' => ['description' => 'Work leads, pipeline, contacts, tasks and conversations. Cannot manage members or system settings.', 'permissions' => $sales],
            'Viewer' => ['description' => 'Read CRM records and reports. Cannot edit sales data, invite members or change system settings.', 'permissions' => $read],
        ];
    }

    public function seed(): void
    {
        $roles = app(RoleRepository::class);
        foreach (static::definitions() as $name => $definition) {
            if (! $roles->getModel()->newQuery()->where('name', $name)->exists()) {
                $roles->create(['name' => $name, 'description' => $definition['description'], 'permission_type' => 'custom', 'permissions' => $definition['permissions']]);
            }
        }
    }
}
