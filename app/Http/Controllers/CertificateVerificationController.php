<?php

namespace App\Http\Controllers;

use App\Domain\Certificates\VerifyCertificateAction;
use App\Http\Requests\LookupCertificateRequest;
use App\Models\InstituteSetting;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CertificateVerificationController extends Controller
{
    public function index(): Response
    {
        $settings = InstituteSetting::current();

        return Inertia::render('certificates/verify', [
            'instituteName' => $settings->institute_name,
            'queriedIdentifier' => '',
            'result' => null,
        ]);
    }

    public function lookup(
        LookupCertificateRequest $request,
        VerifyCertificateAction $action,
    ): Response {
        $code = (string) $request->validated('code');
        $result = $action->execute($code, $request);

        return Inertia::render('certificates/verify', [
            'instituteName' => $result['institute_name'],
            'queriedIdentifier' => strtoupper(trim($code)),
            'result' => $result,
        ]);
    }

    public function show(
        Request $request,
        string $code,
        VerifyCertificateAction $action,
    ): Response {
        $result = $action->execute($code, $request);

        return Inertia::render('certificates/verify', [
            'instituteName' => $result['institute_name'],
            'queriedIdentifier' => strtoupper(trim($code)),
            'result' => $result,
        ]);
    }
}
