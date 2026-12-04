<x-app-layout>
    <x-slot name="header">Editar Ruta: {{ $route->name }}</x-slot>

    <div class="card" style="padding:28px;max-width:720px;">
        <form method="POST" action="{{ route('routes.update', $route->id) }}">
            @csrf
            @method('PUT')

            @if(Auth::user()->role_id === 1)
            <div style="margin-bottom:18px;">
                <label class="form-label">Empresa *</label>
                <select name="company_id" class="form-input" required>
                    @foreach($companies as $company)
                        <option value="{{ $company->id }}" {{ old('company_id', $route->company_id) == $company->id ? 'selected' : '' }}>
                            {{ $company->name }}
                        </option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('company_id')" class="mt-1" />
            </div>
            @endif

            <div style="display:grid;grid-template-columns:180px 1fr;gap:16px;margin-bottom:18px;" class="grid-cols-mobile-1">
                <div>
                    <label class="form-label">Código de Ruta (Nodo) *</label>
                    <input type="number" name="code" min="1" step="1" class="form-input" value="{{ old('code', $route->code) }}" required>
                    <div style="font-size:11px;color:#6B7280;margin-top:4px;">Solo números enteros (único por empresa).</div>
                    <x-input-error :messages="$errors->get('code')" class="mt-1" />
                </div>

                <div>
                    <label class="form-label">Nombre de la Ruta *</label>
                    <input type="text" name="name" class="form-input" value="{{ old('name', $route->name) }}" required>
                    <x-input-error :messages="$errors->get('name')" class="mt-1" />
                </div>
            </div>

            <div style="margin-bottom:18px;">
                <label class="form-label">Descripción / Zona</label>
                <textarea name="description" class="form-input" rows="3">{{ old('description', $route->description) }}</textarea>
                <x-input-error :messages="$errors->get('description')" class="mt-1" />
            </div>

            <div style="margin-bottom:24px;">
                <label style="display:inline-flex;align-items:center;gap:8px;cursor:pointer;font-size:13px;font-weight:600;color:#374151;">
                    <input type="checkbox" name="is_active" value="1" {{ old('is_active', $route->is_active) ? 'checked' : '' }}>
                    Ruta Activa
                </label>
            </div>

            <div style="display:flex;gap:12px;justify-content:flex-end;">
                <a href="{{ route('routes.index') }}" class="btn-secondary">Cancelar</a>
                <button type="submit" class="btn-primary">Actualizar Ruta</button>
            </div>
        </form>
    </div>
</x-app-layout>
