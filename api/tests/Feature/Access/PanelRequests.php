<?php

namespace Tests\Feature\Access;

use App\Models\{AdminPageGrant, Institution, User};
use App\Support\Tenancy;

// A person working in the admin panel by page ticks (D312 / D353 / D359).
trait PanelRequests
{
    /** one request from the panel (X-Admin-Panel: 1) */
    protected function panel(string $method, string $host, string $path, User $as, array $data = [], array $abilities = ['*'])
    {
        $this->app['auth']->forgetGuards();
        return $this->json($method, "http://{$host}/api/v1/{$path}", $data, ['Authorization' => 'Bearer ' . $as->createToken('t', $abilities)->plainTextToken, 'X-Admin-Panel' => '1']);
    }

    /** the person's only ticks: page => view | edit */
    protected function tick(User $u, array $access): User
    {
        Tenancy::as(Institution::findOrFail($u->institution_id), function () use ($u, $access) {
            AdminPageGrant::where('user_id', $u->id)->delete();
            foreach ($access as $page => $level) AdminPageGrant::create(['user_id' => $u->id, 'page_key' => $page, 'access' => $level]);
        });
        $u->forceFill(['must_change_password' => false])->save();
        return $u;
    }
}
