<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Application;

class DashboardController extends Controller
{
    private function getDashboardApplicationQuery(Request &$request): Builder{
        $user = auth()->user();
        $query = Application::query();

        // Filter berdasarkan program studi yang boleh diakses user
        $query->whereHas('studyPrograms', function ($q) use ($user, $request) {
            if ($request->filled('study_program_code')) {
                $q->where('study_program_code', $request->study_program_code)
                    ->where('choice_number', 1);
            } else {
                $q->where('choice_number',1)
                    ->whereIn(
                        'study_program_code',
                        $user->studyPrograms()->select('study_programs.code')
                    );
            }
        });
        return $query;
    }

    private function getDashboardApplicationDocumentQuery(Builder $query, String $documentStatus): Builder{
        switch ($documentStatus) {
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
        return $query;
    }

    private function getDashboardApplicationPaymentQuery(Builder $query, string $paymentType):Builder {
        $query->withSum([
            'payments as total_payment'=> function($q) use ($paymentType){
                $q->where('payment_type', $paymentType)
                    ->where('verification_status', 'approved');
            }
        ], 'amount');
        return $query;
    }

    private function getDashboardApplicationGraduateQuery(Builder $query): Builder{
        $query->whereHas('graduate');
        return $query;
    }

    public function index(Request &$request){
        $user = auth()->user();
        $application = $this->getDashboardApplicationQuery($request);
        $applicationDocumentComplete = $this->getDashboardApplicationDocumentQuery(clone $application, 'complete');
        $applicationDocumentIncomplete = $this->getDashboardApplicationDocumentQuery(clone $application, 'incomplete');
        $applicationDocumentPending = $this->getDashboardApplicationDocumentQuery(clone $application, 'pending');

        $applicationPayment = $this->getDashboardApplicationPaymentQuery(clone $application, 'formulir')->get();

        $applicationGraduate = $this->getDashboardApplicationGraduateQuery(clone $application);

        return view('dashboard.index',[
            'title'=> 'Dashboard',
            'totalApplication'=> $application->count(),
            'totalApplicationDocumentComplete'=> $applicationDocumentComplete->count(),
            'totalApplicationDocumentPending'=> $applicationDocumentPending->count(),
            'totalApplicationDocumentIncomplete'=> $applicationDocumentIncomplete->count(),
            'totalApplicationPaymentApproved'=> $applicationPayment->sum('total_payment'),
            'totalApplicationGraduate'=> $applicationGraduate->count(),
        ]);
    }
}
