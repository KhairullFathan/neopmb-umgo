<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Application;
use Illuminate\Database\Eloquent\Builder;
abstract class Controller
{
    protected function getApplicationQuery(Request &$request): Builder{
        $user = auth()->user();
        $query = Application::query();

        // Filter berdasarkan program studi yang boleh diakses user
        $query->whereHas('studyPrograms', function ($q) use ($user, $request) {
            if ($request->filled('study_program_code')) {
                $q->where('study_program_code', $request->study_program_code)
                    ->where('choice_number', 1);
            } else {
                $q->where('choice_number', 1)
                    ->whereIn(
                        'study_program_code',
                        $user->studyPrograms()->select('study_programs.code')
                    );
            }
        });

        // Pencarian
        if ($request->filled('search')) {
            $search = $request->search;

            $query->whereHas('applicant', function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('identity_number', 'like', "%{$search}%");
            });
        }

        // Filter dokumen
        if ($request->filled('documents')) {
            switch ($request->documents) {

                // Semua dokumen wajib sudah approved
                case 'complete':
                    $query->whereHas(
                        'pmbRegistrationPath.pmbRegistrationDocument',
                        function ($requiredDocument) {
                            $requiredDocument->where('is_required', true);
                        }
                    )->whereDoesntHave(
                        'pmbRegistrationPath.pmbRegistrationDocument',
                        function ($requiredDocument) {
                            $requiredDocument
                                ->where('is_required', true)
                                ->whereDoesntHave(
                                    'applicationDocuments',
                                    function ($uploadedDocument) {
                                        $uploadedDocument
                                            ->whereColumn(
                                                'application_documents.application_id',
                                                'applications.id'
                                            )
                                            ->where('verification_status', 'approved');
                                    }
                                );
                        }
                    );
                    break;

                // Semua dokumen wajib sudah diunggah,
                // tetapi minimal satu belum approved
                case 'pending':
                    $query->whereHas(
                        'pmbRegistrationPath.pmbRegistrationDocument',
                        function ($requiredDocument) {
                            $requiredDocument->where('is_required', true);
                        }
                    )->whereDoesntHave(
                        'pmbRegistrationPath.pmbRegistrationDocument',
                        function ($requiredDocument) {
                            $requiredDocument
                                ->where('is_required', true)
                                ->whereDoesntHave(
                                    'applicationDocuments',
                                    function ($uploadedDocument) {
                                        $uploadedDocument->whereColumn(
                                            'application_documents.application_id',
                                            'applications.id'
                                        );
                                    }
                                );
                        }
                    )->whereHas(
                        'pmbRegistrationPath.pmbRegistrationDocument',
                        function ($requiredDocument) {
                            $requiredDocument
                                ->where('is_required', true)
                                ->whereDoesntHave(
                                    'applicationDocuments',
                                    function ($uploadedDocument) {
                                        $uploadedDocument
                                            ->whereColumn(
                                                'application_documents.application_id',
                                                'applications.id'
                                            )
                                            ->where('verification_status', 'approved');
                                    }
                                );
                        }
                    );
                    break;

                // Minimal satu dokumen wajib belum diunggah
                case 'incomplete':
                    $query->whereHas(
                        'pmbRegistrationPath.pmbRegistrationDocument',
                        function ($requiredDocument) {
                            $requiredDocument
                                ->where('is_required', true)
                                ->whereDoesntHave(
                                    'applicationDocuments',
                                    function ($uploadedDocument) {
                                        $uploadedDocument->whereColumn(
                                            'application_documents.application_id',
                                            'applications.id'
                                        );
                                    }
                                );
                        }
                    );
                    break;
            }
        }


        // Filter periode
        if ($request->filled('period_id')) {
            $query->whereHas('pmbWave', function ($q) use ($request) {
                $q->where('pmb_waves.pmb_period_id', $request->period_id);
            });
        }

        // Filter gelombang
        if ($request->filled('wave_id')) {
            $query->whereHas('pmbWave', function ($q) use ($request) {
                $q->where('pmb_waves.id', $request->wave_id);
            });
        }

        // Filter jalur pendaftaran
        if ($request->filled('registration_path_id')) {
            $query->whereHas('pmbRegistrationPath', function ($q) use ($request) {
                $q->where(
                    'pmb_registration_paths.id',
                    $request->registration_path_id
                );
            });
        }

        return $query->orderBy('registration_number', 'DESC');
    }
}
