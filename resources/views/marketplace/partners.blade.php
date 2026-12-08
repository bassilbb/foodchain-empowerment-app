@extends('marketplace.layouts.app')

@section('content')
    <div class="mb-6 rounded-[28px] bg-gradient-to-r from-emerald-800 via-emerald-700 to-teal-700 p-6 md:p-8 text-white shadow-[0_20px_50px_rgba(6,95,70,0.22)]">
        <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-emerald-100">Working together</p>
        <h1 class="text-2xl md:text-3xl font-extrabold mt-2">Our Partners</h1>
        <p class="text-emerald-100 mt-2 max-w-2xl">The organisations and sponsors helping FoodChain make affordable, quality food accessible to every community.</p>
    </div>

    @if ($partners->isEmpty())
        <div class="bg-white rounded-2xl shadow-sm p-16 text-center">
            <div class="text-6xl mb-4">🤝</div>
            <h3 class="text-xl font-bold text-gray-800 mb-2">No partners yet</h3>
            <p class="text-sm text-gray-500">Check back soon.</p>
        </div>
    @else
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach ($partners as $partner)
                <div class="group bg-white rounded-[22px] border border-gray-100 shadow-[0_16px_35px_rgba(15,23,42,0.05)] hover:shadow-[0_20px_45px_rgba(15,23,42,0.07)] transition-all p-5 flex flex-col">
                    <div class="h-24 rounded-2xl bg-gradient-to-br from-emerald-50 to-emerald-100 flex items-center justify-center overflow-hidden mb-4">
                        @if ($partner->logoSrc())
                            <img src="{{ $partner->logoSrc() }}" alt="{{ $partner->name }}" class="max-h-20 max-w-[80%] object-contain" loading="lazy">
                        @else
                            <span class="text-emerald-700 text-3xl font-extrabold">{{ strtoupper(substr($partner->name, 0, 1)) }}</span>
                        @endif
                    </div>
                    <h3 class="font-bold text-gray-900">{{ $partner->name }}</h3>
                    @if ($partner->description)
                        <p class="text-sm text-gray-600 mt-1 flex-1">{{ $partner->description }}</p>
                    @else
                        <div class="flex-1"></div>
                    @endif
                    @if ($partner->website_url)
                        <a href="{{ $partner->website_url }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 mt-4 text-sm font-semibold text-emerald-700 hover:text-emerald-800">
                            Visit website
                            <span aria-hidden="true">↗</span>
                        </a>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
@endsection
