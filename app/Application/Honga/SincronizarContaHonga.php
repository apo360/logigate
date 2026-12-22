<?php

namespace App\Application\Honga;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SincronizarContaHonga
{
    public function execute(array $profile): User
    {
        $id = filter_var($profile['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $email = $profile['email'] ?? null;
        if (! $id || ! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)
            || ! is_string($profile['nome'] ?? null) || trim($profile['nome']) === '') {
            throw ValidationException::withMessages(['honga' => 'Preenche o nome e um email válido na tua conta Honga Yetu.']);
        }

        return DB::transaction(function () use ($id, $email, $profile) {
            $user = User::where('honga_user_id', $id)->lockForUpdate()->first();
            if (User::where('email', $email)->when($user, fn ($q) => $q->whereKeyNot($user->id))->exists()) {
                throw ValidationException::withMessages(['honga' => 'Já existe uma conta local com este email. A ligação das contas requer confirmação do titular.']);
            }
            if ($user && ($user->honga_disabled_at || $user->is_blocked || ! $user->is_active)) {
                throw ValidationException::withMessages(['honga' => 'Esta conta está desactivada.']);
            }
            if (! $user) {
                $user = new User;
                $user->password = Hash::make(Str::random(64));
                $user->is_active = true;
                $user->password_changed = true;
                $user->honga_user_id = $id;
            }
            $user->name = mb_substr($profile['nome'], 0, 255);
            $user->email = $email;
            $user->save();

            return $user;
        });
    }
}
