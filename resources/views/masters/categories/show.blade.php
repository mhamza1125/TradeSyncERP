@extends('index')

@section('title', 'Category: ' . $category->category_name . ' - TradeSyncERP')

@section('content')
<x-ts.page :title="$category->category_name" :status="$category->status ? 'Active' : 'Inactive'" :crumbs="['Categories' => route('masters.categories.index'), $category->category_name]">
    @can('categories.edit')
    <x-slot:actions>
        <a href="{{ route('masters.categories.edit', $category) }}" class="btn btn-primary"><i class="feather-edit-3 me-2"></i>Edit</a>
    </x-slot:actions>
    @endcan

    <div class="card"><div class="card-body">
        <x-ts.facts :items="['Category name' => $category->category_name]" />
    </div></div>
</x-ts.page>
@endsection
