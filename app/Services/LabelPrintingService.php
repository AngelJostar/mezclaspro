<?php

namespace App\Services;

use App\Models\LabelPrint;
use App\Models\LabelReprintRequest;
use App\Models\User;
use App\Notifications\LabelReprintUpdated;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class LabelPrintingService
{
    public const INITIAL_COPIES = 3;
    public const REPRINT_COPIES = 1;
    public const NUTRITION = 'nutrition_request';
    public const ONCOLOGY = 'oncology_mixture';

    public function canAuthorizeReprint(?User $user): bool
    {
        // Personnel lists the current position first, followed by previous positions.
        return $user !== null
            && $this->canRequestReprint($user)
            && $user->hasRole('Admin')
            && ($user->personnelProfile?->positions[0] ?? null) === 'Responsable sanitario';
    }

    public function canRequestReprint(User $user): bool
    {
        return $user->is_active && !$user->isInstitutionAccount()
            && !$user->hasAnyRole(['Cliente', 'cliente', 'Institucion']);
    }

    public function permissionFor(string $type): string
    {
        return match ($type) {
            self::NUTRITION => 'nutricionales_solicitudes_index',
            self::ONCOLOGY => 'oncologicos_mezclas_index',
        };
    }

    public function labelPage(string $type, Model $document): string
    {
        return route(match ($type) {
            self::NUTRITION => 'admin.nutricionales.solicitudes.etiqueta',
            self::ONCOLOGY => 'admin.oncologicos.mezclas.etiqueta',
        }, $document);
    }

    public function reprintViewData(Model $document, string $type, User $viewer, bool $hasPrints): array
    {
        $canRequest = $this->canRequestReprint($viewer);
        $canApprove = $this->canAuthorizeReprint($viewer);
        $open = $this->requestsFor($document, $type)->whereNull('label_print_id');

        return [
            'canRequestReprint' => $canRequest,
            'ownReprint' => $hasPrints && $canRequest ? (clone $open)->where('requested_by', $viewer->id)->first() : null,
            'pendingReprints' => $hasPrints && $canApprove
                ? $open->whereNull('authorized_at')->with('requester:id,name,lastname')->oldest('id')->get()
                : collect(),
            'reprintRequestRoute' => route('admin.labels.reprints.store', ['type' => $type, 'document' => $document->getKey()]),
        ];
    }

    public function requestReprint(Model $document, string $type, User $requester): LabelReprintRequest
    {
        if (!$this->canRequestReprint($requester)) throw new AuthorizationException();

        return DB::transaction(function () use ($document, $type, $requester) {
            $this->lockDocument($document);
            if (!$this->printsFor($document, $type)->exists()) {
                throw ValidationException::withMessages(['reprint' => 'Imprime primero las tres etiquetas iniciales.']);
            }

            $open = $this->requestsFor($document, $type)
                ->where('requested_by', $requester->id)->whereNull('label_print_id')->first();
            if ($open) return $open;

            $recipients = User::role('Admin')->where('is_active', true)->with(['roles', 'personnelProfile'])
                ->get()->filter(fn (User $user) => $this->canAuthorizeReprint($user) && $user->can($this->permissionFor($type)));
            if ($recipients->isEmpty()) {
                throw ValidationException::withMessages(['reprint' => 'No hay una persona responsable sanitaria disponible para autorizar esta etiqueta.']);
            }

            $reprint = LabelReprintRequest::create([
                'document_type' => $type, 'document_id' => $document->getKey(), 'requested_by' => $requester->id,
            ]);
            foreach ($recipients as $recipient) {
                $this->notifyReprint($recipient, $document, $type, false);
            }

            return $reprint;
        });
    }

    public function approveReprint(Model $document, LabelReprintRequest $reprint, User $authorizer, string $password): void
    {
        if (!$this->canAuthorizeReprint($authorizer)) throw new AuthorizationException();
        if (!Hash::check($password, $authorizer->password)) {
            throw ValidationException::withMessages(['password' => 'La contraseña no es correcta.']);
        }

        DB::transaction(function () use ($document, $reprint, $authorizer) {
            $this->lockDocument($document);
            $current = $this->requestsFor($document, $reprint->document_type)->findOrFail($reprint->id);
            if ($current->authorized_at !== null) {
                throw ValidationException::withMessages(['reprint' => 'Esta solicitud ya fue autorizada.']);
            }

            $current->update(['authorized_by' => $authorizer->id, 'authorized_at' => now()]);
            $this->notifyReprint($current->requester, $document, $current->document_type, true);
        });
    }

    public function summary(string $documentType, int $documentId): array
    {
        $query = LabelPrint::query()
            ->where('document_type', $documentType)
            ->where('document_id', $documentId);

        return [
            'has_prints' => (clone $query)->exists(),
            'copies' => (int) (clone $query)->sum('copies'),
            'events' => (int) (clone $query)->count(),
            'history' => (clone $query)
                ->with(['requester:id,name,lastname,username', 'authorizer:id,name,lastname,username'])
                ->latest('id')
                ->get(),
        ];
    }

    public function recordPrint(
        Model $document,
        string $documentType,
        User $user,
        ?int $reprintId,
        ?string $ipAddress
    ): LabelPrint {
        return DB::transaction(function () use ($document, $documentType, $user, $reprintId, $ipAddress) {
            $this->lockDocument($document);
            $hasPrints = $this->printsFor($document, $documentType)->exists();
            $reprint = null;

            if ($hasPrints) {
                if (!$this->canRequestReprint($user)) throw new AuthorizationException();
                if ($reprintId !== null) {
                    $reprint = $this->requestsFor($document, $documentType)->where('requested_by', $user->id)
                        ->whereNotNull('authorized_at')->whereNotNull('authorized_by')->whereNull('label_print_id')->find($reprintId);
                }
            }
            if (($hasPrints && !$reprint) || (!$hasPrints && $reprintId !== null)) {
                throw ValidationException::withMessages(['reprint' => 'Necesitas una autorización vigente para imprimir esta etiqueta adicional.']);
            }

            $print = LabelPrint::create([
                'document_type' => $documentType,
                'document_id' => $document->getKey(),
                'copies' => $hasPrints ? self::REPRINT_COPIES : self::INITIAL_COPIES,
                'print_type' => $hasPrints ? LabelPrint::TYPE_REPRINT : LabelPrint::TYPE_INITIAL,
                'requested_by' => $user->id,
                'authorized_by' => $reprint?->authorized_by,
                'ip_address' => $ipAddress,
            ]);
            $reprint?->update(['label_print_id' => $print->id]);

            return $print;
        });
    }

    private function lockDocument(Model $document): void
    {
        $document::query()->whereKey($document->getKey())->lockForUpdate()->firstOrFail();
    }

    private function printsFor(Model $document, string $type): Builder
    {
        return LabelPrint::where('document_type', $type)->where('document_id', $document->getKey());
    }

    private function requestsFor(Model $document, string $type): Builder
    {
        return LabelReprintRequest::where('document_type', $type)->where('document_id', $document->getKey());
    }

    private function notifyReprint(User $recipient, Model $document, string $type, bool $approved): void
    {
        $label = $type === self::NUTRITION ? 'Solicitud nutricional' : 'Mezcla oncológica';
        $recipient->notifyNow(new LabelReprintUpdated(
            $this->labelPage($type, $document), $label.' #'.$document->getKey(), $approved,
        ));
    }
}
