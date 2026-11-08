<?php

namespace App\Enums;

/**
 * What a team member may do beyond their own work. The superadmin sets them
 * per person on the Permissions page; otherwise the role's defaults apply.
 */
enum Permission: string
{
    use HasOptions;

    case SeeAll = 'see_all';
    case OfficePages = 'office';
    case EditPayments = 'edit_payments';
    case DeleteSales = 'delete_sales';
    case Team = 'team';
    case SalesTeam = 'sales_team';
    case Settings = 'settings';
    case Activity = 'activity';
    case Impersonate = 'impersonate';
    case Suppliers = 'suppliers';
    case Installs = 'installs';

    public function label(): string
    {
        return match ($this) {
            self::SeeAll => 'Every sale and install',
            self::OfficePages => 'Office pages',
            self::EditPayments => 'Change payments',
            self::DeleteSales => 'Delete sales',
            self::Team => 'Team members',
            self::SalesTeam => 'Sales staff',
            self::Settings => 'Settings',
            self::Activity => 'Activity log',
            self::Impersonate => 'Sign in as others',
            self::Suppliers => 'Suppliers and purchases',
            self::Installs => 'Installs and engineers',
        };
    }

    public function help(): string
    {
        return match ($this) {
            self::SeeAll => 'See and work on every sale and client.',
            self::OfficePages => 'Payments, install costs, sales team, engineers, reports and devices.',
            self::EditPayments => 'Change or remove money already received on a sale.',
            self::DeleteSales => 'Delete a sale for good.',
            self::Team => 'Add, edit and switch off team members.',
            self::SalesTeam => 'Add, edit and remove people with the Sales role, nobody else.',
            self::Settings => 'Company, branding and install settings.',
            self::Activity => 'Who did what and when.',
            self::Impersonate => 'See the CRM exactly as another team member does.',
            self::Suppliers => 'Record device purchases from suppliers and pay what is owed.',
            self::Installs => 'Give installs to engineers, start and finish them, keep engineer days, approve costs, see engineers and feedback.',
        };
    }
}
