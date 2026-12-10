<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

class Uploads
{
    /**
     * Every file sent under a repeating key (`photos[0]`, `photos[1]`…) plus, for older
     * clients, one under a single key. Always a plain list of uploaded files.
     *
     * @return list<UploadedFile>
     */
    public static function many(Request $request, string $single, string $multiple): array
    {
        $files = [];

        $one = $request->file($single);
        if ($one instanceof UploadedFile) {
            $files[] = $one;
        }

        $many = $request->file($multiple);
        if ($many instanceof UploadedFile) {
            $many = [$many];
        }
        foreach ((array) $many as $file) {
            if ($file instanceof UploadedFile) {
                $files[] = $file;
            }
        }

        return $files;
    }
}
