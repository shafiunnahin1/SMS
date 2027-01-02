<?php

namespace App\Http\Requests\Push;

use Illuminate\Foundation\Http\FormRequest;

// D365 PUSH.1: the names are the contract with the IPS Live app (owner/push-github-session-brief.md). `web` (D378 WPUSH.1) is a browser on
// the institution's own site; the mobile API does not take it, and the central host takes nothing else
class PushDeviceRequest extends FormRequest
{
    public function authorize(): bool { return true; }   // one's own phone only: the controller takes the signed-in user

    public function rules(): array
    {
        return ['device_uuid' => 'required|uuid', 'platform' => $this->user()?->institution_id === null ? 'required|in:web' : 'required|in:android,ios,web', 'app_version' => 'required|string|max:20', 'push_token' => 'present|nullable|string|max:255'];
    }
}
