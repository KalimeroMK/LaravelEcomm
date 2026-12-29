<?php

declare(strict_types=1);

use App\Rules\MatchOldPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Modules\User\Models\User;

test('match old password rule compares against the current password', function (string $input, bool $passes) {
    $this->actingAs(User::factory()->create(['password' => Hash::make('current-secret')]));

    $validator = Validator::make(
        ['current_password' => $input],
        ['current_password' => [new MatchOldPassword]],
    );

    expect($validator->passes())->toBe($passes);

    if (! $passes) {
        expect($validator->errors()->first('current_password'))
            ->toBe('Current password must match with old password');
    }
})->with([
    'matching password' => ['current-secret', true],
    'wrong password' => ['something-else', false],
]);
