@extends('layouts.app')
@section('title', 'Chuyên khoa')
@section('content')
    <div class="page-heading">
        <div>
            <p class="eyebrow">Quản trị</p>
            <h1>Chuyên khoa</h1>
            <p class="subtitle">Thêm, cập nhật hoặc ẩn chuyên khoa khỏi danh mục công khai.</p>
        </div>
    </div>

    <div class="card form-card">
        <form method="POST" action="{{ route('admin.specialties.store') }}">
            @csrf
            <div class="form-grid">
                <div class="form-group">
                    <label for="new-specialty-name">Tên chuyên khoa</label>
                    <input class="form-control" id="new-specialty-name" name="name" value="{{ old('name') }}" maxlength="255" required>
                </div>
                <div class="form-group">
                    <label for="new-specialty-description">Mô tả</label>
                    <input class="form-control" id="new-specialty-description" name="description" value="{{ old('description') }}" maxlength="2000">
                </div>
            </div>
            <button class="btn btn-primary" type="submit">Thêm chuyên khoa</button>
        </form>
    </div>

    <div class="card table-wrap" style="margin-top:22px;">
        <table>
            <thead>
                <tr>
                    <th>Tên</th>
                    <th>Số bác sĩ</th>
                    <th>Mô tả</th>
                    <th>Trạng thái</th>
                    <th>Thao tác</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($specialties as $specialty)
                    <tr>
                        @php($specialtyFormId = 'specialty-update-'.$specialty->id)
                        <td>
                            <input class="form-control" id="specialty-name-{{ $specialty->id }}" name="name" form="{{ $specialtyFormId }}" value="{{ $specialty->name }}" maxlength="255" aria-label="Tên chuyên khoa" required>
                        </td>
                        <td>{{ $specialty->doctors_count }}</td>
                        <td>
                            <input class="form-control" id="specialty-description-{{ $specialty->id }}" name="description" form="{{ $specialtyFormId }}" value="{{ $specialty->description }}" maxlength="2000" aria-label="Mô tả chuyên khoa">
                        </td>
                        <td>
                            <select class="form-control" id="specialty-status-{{ $specialty->id }}" name="is_active" form="{{ $specialtyFormId }}" aria-label="Trạng thái chuyên khoa">
                                <option value="1" @selected($specialty->is_active)>Đang hiển thị</option>
                                <option value="0" @selected(! $specialty->is_active)>Đã ẩn</option>
                            </select>
                        </td>
                        <td>
                            <form id="{{ $specialtyFormId }}" method="POST" action="{{ route('admin.specialties.update', $specialty) }}">
                                @csrf
                                @method('PATCH')
                                <button class="btn btn-primary" type="submit">Lưu</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="empty-state">Chưa có chuyên khoa nào.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div style="margin-top:20px;">{{ $specialties->links() }}</div>
@endsection
