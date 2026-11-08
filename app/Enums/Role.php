<?php

namespace App\Enums;

enum Role: string
{
    use HasOptions;

    case Admin = 'admin';
    case Accountant = 'accountant';
    case Manager = 'manager';
    case HeadOfSales = 'head_of_sales';
    case Sales = 'sales';
    case Engineer = 'engineer';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrator',
            self::Accountant => 'Accountant',
            self::Manager => 'Manager',
            self::HeadOfSales => 'Head of sales',
            self::Sales => 'Sales',
            self::Engineer => 'Engineer',
        };
    }

    /**
     * What the role may do when the superadmin has not set the person's own
     * permissions. Administrators get everything; the accountant reads every
     * report but changes nothing (User::isViewOnly); managers run the office; the head of sales runs everything about sales and the
     * sales staff, nothing about engineers; sales staff and engineers see their
     * own work.
     *
     * @return list<Permission>
     */
    public function defaultPermissions(): array
    {
        return match ($this) {
            self::Admin => Permission::cases(),
            self::Accountant => [Permission::SeeAll, Permission::OfficePages, Permission::Installs, Permission::Suppliers],
            self::Manager => [Permission::SeeAll, Permission::OfficePages, Permission::Installs],
            self::HeadOfSales => [Permission::SeeAll, Permission::SalesTeam],
            self::Sales, self::Engineer => [],
        };
    }
}
