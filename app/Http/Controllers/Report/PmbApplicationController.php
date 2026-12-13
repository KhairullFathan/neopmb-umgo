<?php

namespace App\Http\Controllers\Report;

use App\Http\Controllers\Controller;
use App\Models\ApplicationPayment;
use App\Models\StudyProgram;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\Application;
use App\Models\User;
use App\Models\Applicant;
use App\Models\PmbPeriod;
use App\Models\PmbWave;
use App\Models\PmbWavePath;
use App\Models\ApplicationDocuments;
use App\Models\ApplicationStudyProgram;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\ApplicationsExport;
use App\Exports\ApplicationSheetExport;

class PmbApplicationController extends Controller
{

    public function index(Request &$request){
        $user = auth()->user();
        $query = $this->getApplicationQuery($request);
        $data = $query->paginate(25)->withQueryString();

        $studyPrograms = StudyProgram::query()
            ->whereIn(
                'code',
                $user->studyPrograms()->select('study_programs.code')
            )
            ->orderBy('faculty_code')
            ->orderBy('code')
            ->get();

        $pmbWaves = PmbWave::query()
            ->when($request->filled('period_id'), function ($q) use ($request) {
                $q->where('pmb_period_id', $request->period_id);
            })
            ->orderBy('pmb_period_id', 'desc')
            ->orderBy('code', 'desc')
            ->get();

        $pmbWavePaths = PmbWavePath::query()
            ->when($request->filled('wave_id'), function ($q) use ($request) {
                $q->where('pmb_wave_id', $request->wave_id);
            })
            ->get();

        return view('report.pmb-application.index', [
            'title' => 'Data Formulir',
            'periods' => PmbPeriod::orderBy('id', 'desc')->pluck('name', 'id'),
            'pmbWaves' => $pmbWaves,
            'pmbWavePaths' => $pmbWavePaths,
            'studyPrograms' => $studyPrograms,
            'data' => $data,
        ]);
    }

    public function show(Application &$application){
        $payment = $application->payments()->where(
            'payment_type','formulir'
        )->first();
        return view('report.pmb-application.show',[
            'title'=> 'Data Formulir '.$application->registration_number,
            'payment'=> $payment,
            'data'=> $application,
        ]);
    }

    public function export(Request &$request){
        $user = auth()->user();
        $studyPrograms = StudyProgram::query()
            ->whereIn(
                'code',
                $user->studyPrograms()->select('study_programs.code')
            )
            ->when(
                $request->filled('study_program_code'),
                function ($q) use ($request) {
                    $q->where('code', $request->study_program_code);
                }
            )
            ->orderBy('faculty_code', 'ASC')
            ->orderBy('code', 'ASC')
            ->get();
        $sheets = [];

        foreach ($studyPrograms as $studyProgram) {
            // Gunakan query utama dengan seluruh filter index.
            $query = $this->getApplicationQuery($request);
            // Batasi data untuk program studi yang sedang diproses.
            $query->whereHas('studyPrograms', function ($q) use ($studyProgram, $request) {
                $q->where(
                    'study_program_code',
                    $studyProgram->code
                );
                // Mengikuti aturan index:
                // jika prodi dipilih, hanya pilihan pertama.
                if ($request->filled('study_program_code')) {
                    $q->where('choice_number', 1);
                }
            });
            // Nama sheet menggunakan nama program studi.
            $sheets[] = new ApplicationSheetExport(
                $query,
                $studyProgram->name
            );
        }
        /*
        |--------------------------------------------------------------------------
        | Validasi Sheet
        |--------------------------------------------------------------------------
        */
        if (empty($sheets)) {
            return redirect()
                ->back()
                ->with('error', 'Tidak ada program studi yang dapat diekspor.');
        }
        /*
        |--------------------------------------------------------------------------
        | Download Excel
        |--------------------------------------------------------------------------
        */

        return Excel::download(
            new ApplicationsExport($sheets),
            'data-pendaftaran-' . now()->format('Ymd-His') . '.xlsx'
        );
    }
}
