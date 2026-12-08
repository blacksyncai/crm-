<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\Contact\Repositories\PersonRepository;
use Webkul\Workspace\Ai\AiException;
use Webkul\Workspace\Ai\Assistant;
use Webkul\Workspace\Models\AiBriefProxy;

class AiController extends Controller
{
    public function __construct(
        protected Assistant $assistant,
        protected OrganizationRepository $organizationRepository,
        protected PersonRepository $personRepository
    ) {}

    /**
     * Generate (and keep) a brief on a lead.
     */
    public function brief(int $id): JsonResponse
    {
        $organization = $this->organization($id);

        try {
            $content = $this->assistant->brief($organization);
        } catch (AiException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        AiBriefProxy::modelClass()::query()->updateOrCreate(
            ['organization_id' => $organization->id],
            ['content' => $content, 'generated_by' => $this->currentUser()->id]
        );

        return response()->json([
            'brief' => $content,
            'html' => view('workspace::leads._brief', [
                'brief' => $content,
                'generatedAt' => now(),
                'generatedBy' => $this->currentUser()->name,
            ])->render(),
        ]);
    }

    /**
     * Draft an email to one of the lead's contacts.
     */
    public function draftEmail(int $id): JsonResponse
    {
        $organization = $this->organization($id);

        $data = $this->validate(request(), [
            'person_id' => 'nullable|integer',
            'instruction' => 'nullable|string|max:1000',
        ]);

        $person = ! empty($data['person_id'])
            ? $organization->persons->firstWhere('id', (int) $data['person_id'])
            : $organization->persons->first();

        try {
            $draft = $this->assistant->draftEmail($organization, $person, trim((string) ($data['instruction'] ?? '')), $this->currentUser()->name);
        } catch (AiException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json($draft);
    }

    /**
     * Rewrite a piece of text.
     */
    public function rewrite(): JsonResponse
    {
        $data = $this->validate(request(), [
            'text' => 'required|string|max:8000',
            'mode' => 'nullable|in:clean,shorter,friendlier,formal',
        ]);

        try {
            return response()->json(['text' => $this->assistant->rewrite($data['text'], $data['mode'] ?? 'clean')]);
        } catch (AiException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    /**
     * A lead the signed-in user may see.
     */
    protected function organization(int $id)
    {
        $organization = $this->organizationRepository->with(['persons', 'user'])->findOrFail($id);

        $this->ensureOwnerVisible($organization->user_id);

        return $organization;
    }
}
