<?php

namespace App\Http\Controllers\Api\Lms;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Lms\LmsCertificate;

class LmsCertificateController extends Controller
{
    /**
     * List certificates for authenticated student.
     */
    public function index(Request $request)
    {
        $user = $request->user();

        $certificates = LmsCertificate::with('course:id,title,category,level')
            ->where('user_id', $user->id)
            ->orderBy('issued_at', 'desc')
            ->get()
            ->map(function ($cert) {
                return [
                    'id'               => $cert->id,
                    'course_id'        => $cert->course_id,
                    'course_title'     => $cert->course ? $cert->course->title : 'Unknown Course',
                    'certificate_code' => $cert->certificate_code,
                    'issued_at'        => $cert->issued_at ? $cert->issued_at->toIso8601String() : null,
                    'pdf_url'          => $cert->pdf_path ? url('storage/' . $cert->pdf_path) : null,
                ];
            });

        return response()->json([
            'status'       => 'success',
            'count'        => $certificates->count(),
            'certificates' => $certificates,
        ]);
    }
}
