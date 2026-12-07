<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\IndexPatientRequest;
use App\Http\Requests\StorePatientRequest;
use App\Http\Requests\UpdatePatientRequest;
use App\Models\Patient;
use App\Support\QueryHelper;
use Illuminate\Http\JsonResponse;

class PatientController extends Controller
{
    /**
     * Lista os pacientes da organização autenticada.
     */
    public function index(IndexPatientRequest $request): JsonResponse
    {
        $query = Patient::query();

        $search = $request->validated('q');

        if ($search !== null && $search !== '') {
            $cpf = preg_replace('/\D/', '', $search);

            $query->where(function ($builder) use ($search, $cpf) {
                QueryHelper::whereLikeInsensitive($builder, 'name', $search);
                QueryHelper::orWhereLikeInsensitive($builder, 'social_name', $search);

                if ($cpf !== '') {
                    $escapedCpf = QueryHelper::escapeLike($cpf);
                    $builder->orWhere('cpf', 'LIKE', "%{$escapedCpf}%");
                }
            });
        }

        $status = $request->validated('status');
        if ($status !== null) {
            $query->where('status', $status);
        }

        $patients = $query
            ->orderBy('name')
            ->paginate(
                $request->validated('per_page') ?? 15
            );

        return response()->json($patients);
    }

    /**
     * Cadastra um novo paciente.
     */
    public function store(StorePatientRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['status'] = $data['status'] ?? 'active';

        $patient = Patient::create($data);

        return response()->json([
            'message' => 'Paciente cadastrado com sucesso.',
            'data' => $patient,
        ], 201);
    }

    public function show(int $patient): JsonResponse
    {
        $record = Patient::findOrFail($patient);

        return response()->json([
            'data' => $record,
        ]);
    }

    public function update(
        UpdatePatientRequest $request,
        int $patient
    ): JsonResponse {
        $record = Patient::findOrFail($patient);

        $record->update($request->validated());

        return response()->json([
            'message' => 'Paciente atualizado com sucesso.',
            'data' => $record->fresh(),
        ]);
    }
}
