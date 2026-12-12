<?php

declare(strict_types=1);

namespace SarrSelectReg\Photos;

use SarrSelectReg\Core\Request;

/**
 * What the photo pages read from a request: the number in the address, and
 * the details form (caption, date, privacy, clone, reason). Shared by
 * PhotoController and PhotoUploadController, so both read them the same way.
 * Every method is static and works only on what it is given.
 */
final class PhotoInput
{
    /** @return array<string, mixed> the details as submitted (the date as an array) */
    public static function details(Request $request): array
    {
        $date = $request->postValue('taken_date');

        return [
            'caption'    => $request->post('caption'),
            'taken_date' => is_array($date) ? $date : [],
            'is_private' => $request->checked('is_private'),
            'clone_id'   => $request->post('clone_id'),
            'reason'     => $request->post('reason'),
        ];
    }

    /**
     * The number in the address ({id}), or null when it is not one.
     *
     * @param array<string, string> $params
     */
    public static function number(array $params): ?int
    {
        $id = $params['id'] ?? '';

        return ctype_digit($id) ? (int) $id : null;
    }
}
