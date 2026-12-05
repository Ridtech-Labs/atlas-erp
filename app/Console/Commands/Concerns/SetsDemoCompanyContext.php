<?php

declare(strict_types=1);

namespace App\Console\Commands\Concerns;

use App\Core\Tenancy\Models\Company;

trait SetsDemoCompanyContext
{
    private function setDemoCompanyContext(Company $company): void
    {
        session(['active_company_id' => $company->getKey()]);
    }
}
