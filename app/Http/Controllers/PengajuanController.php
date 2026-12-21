<?php

namespace App\Http\Controllers;

use App\Http\Requests\IndexPengajuanRequest;
use App\Http\Requests\PengajuanRequest;
use App\Http\Resources\PengajuanResource;
use App\Models\Pengajuan;
use App\Services\PengajuanService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class PengajuanController extends Controller
{
    public function __construct(private readonly PengajuanService $service) {}

    public function index(IndexPengajuanRequest $request): AnonymousResourceCollection
    {
        return PengajuanResource::collection(
            $this->service->paginate($request->user(), $request->validated())
        );
    }

    public function store(PengajuanRequest $request): PengajuanResource
    {
        return new PengajuanResource($this->service->create($request->user(), $request->validated()));
    }

    public function show(Pengajuan $pengajuan): PengajuanResource
    {
        Gate::authorize('view', $pengajuan);

        return new PengajuanResource($pengajuan);
    }

    public function update(PengajuanRequest $request, Pengajuan $pengajuan): PengajuanResource
    {
        return new PengajuanResource(
            $this->service->update($pengajuan, $request->user(), $request->validated())
        );
    }

    public function destroy(Pengajuan $pengajuan): Response
    {
        Gate::authorize('delete', $pengajuan);
        $this->service->delete($pengajuan);

        return response()->noContent();
    }
}
