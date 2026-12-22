<?php

declare(strict_types=1);

namespace TranquilTools\CrudBuilder\Tests\Support;

use Illuminate\Foundation\Auth\User;

class ProbeArticlePolicy
{
    public function update(User $user, ProbeArticle $probeArticle): bool
    {
        return $probeArticle->getAttribute('title') !== 'Locked';
    }
}
