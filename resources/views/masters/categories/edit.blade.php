@extends('index')

@section('title', 'Edit Category - TradeSyncERP')

@section('content')
<div class="nxl-content">
            <div class="page-header">
                <div class="page-header-left d-flex align-items-center">
                    <div class="page-header-title"><h5 class="m-b-10">Product Categories</h5></div>
                    <ul class="breadcrumb">
                        <li class="breadcrumb-item"><a href="{{ route('masters.categories.index') }}">Categories</a></li>
                    </ul>
                </div>
                <div class="page-header-right ms-auto">
                    <div class="d-flex align-items-center gap-2">
                        <a href="{{ route('masters.categories.index') }}" class="btn btn-light-brand">
                            <i class="feather-arrow-left me-2"></i><span>Back</span>
                        </a>
                        <button type="submit" form="categoryForm" class="btn btn-primary">
                            <i class="feather-save me-2"></i><span>Update Category</span>
                        </button>
                    </div>
                </div>
            </div>

            <div class="main-content">
                @include('partials.flash-messages')

                <form id="categoryForm" action="{{ route('masters.categories.update', $category) }}" method="POST">
                    @csrf @method('PUT')
                    @include('masters.categories._form')
                </form>
            </div>
        </div>
@endsection
