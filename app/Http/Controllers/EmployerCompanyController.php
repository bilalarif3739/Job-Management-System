<?php

namespace App\Http\Controllers;

use App\Http\Resources\CompanyResource;
use App\Http\Resources\RegistrationResource;
use App\Models\Company;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class EmployerCompanyController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $company = $request->user()->company;

        return Response::success('Employer profile retrieved successfully.', [
            'user' => new RegistrationResource($request->user()),
            'company' => $company ? new CompanyResource($company) : null,
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $company = $request->user()->company;
        $nameRules = $company
            ? ['sometimes', 'required', 'string', 'max:255']
            : ['required', 'string', 'max:255'];

        $validated = $request->validate([
            'name' => $nameRules,
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'website' => ['sometimes', 'nullable', 'url', 'max:255'],
            'location' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $slug = $company && ! \array_key_exists('name', $validated)
            ? $company->slug
            : $this->uniqueSlug($validated['name'], $company);

        if (! $company) {
            $company = new Company([
                'owner_id' => $request->user()->getKey(),
                'status' => Company::STATUS_PENDING,
            ]);
        }

        $company->fill($validated);
        $company->slug = $slug;
        $company->save();

        return Response::success('Employer profile saved successfully.', [
            'company' => new CompanyResource($company->fresh()),
        ]);
    }

    public function updateLogo(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'logo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $company = $request->user()->company;
        if (! $company) {
            return Response::error('Create the company profile before uploading a logo.', 409);
        }

        $file = $validated['logo'];
        $newPath = $file->storePublicly('company-logos', 'public');

        if (! \is_string($newPath) || $newPath === '') {
            Log::error('Unable to store a company logo.', ['company_id' => $company->getKey()]);

            return Response::error('Unable to save the company logo.', 500);
        }

        $oldPath = $company->logo_path;
        $company->update(['logo_path' => $newPath]);

        if ($oldPath && $oldPath !== $newPath && ! Storage::disk('public')->delete($oldPath)) {
            Log::warning('Unable to remove a replaced company logo.', [
                'company_id' => $company->getKey(),
                'path' => $oldPath,
            ]);
        }

        return Response::success('Company logo updated successfully.', [
            'company' => new CompanyResource($company->fresh()),
        ]);
    }

    public function deleteLogo(Request $request): JsonResponse
    {
        $company = $request->user()->company;
        if (! $company) {
            return Response::error('Company profile not found.', 404);
        }

        $oldPath = $company->logo_path;
        if (
            $oldPath && Storage::disk('public')->exists($oldPath)
            && ! Storage::disk('public')->delete($oldPath)
        ) {
            Log::error('Unable to remove a company logo.', ['company_id' => $company->getKey()]);

            return Response::error('Unable to remove the company logo.', 500);
        }

        $company->update(['logo_path' => null]);

        return Response::success('Company logo removed successfully.', [
            'company' => new CompanyResource($company->fresh()),
        ]);
    }

    private function uniqueSlug(string $name, ?Company $company): string
    {
        $baseSlug = Str::slug($name) ?: 'company';
        $slug = $baseSlug;
        $suffix = 2;

        while (
            Company::withTrashed()
                ->where('slug', $slug)
                ->when($company, fn ($query) => $query->whereKeyNot($company->getKey()))
                ->exists()
        ) {
            $slug = $baseSlug.'-'.$suffix++;
        }

        return $slug;
    }
}
