@if ($paginator->hasPages())
    <style>
        .app-pagination-wrapper {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            margin-top: 1.25rem;
            padding-top: 1rem;
            border-top: 1px solid var(--border-color, #e2e8f0);
        }
        .app-pagination-info {
            font-size: 0.85rem;
            color: var(--text-muted, #475569);
        }
        .app-pagination-info strong {
            color: var(--slate-800, #1e293b);
            font-weight: 600;
        }
        .app-pagination {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            list-style: none;
            margin: 0;
            padding: 0;
            flex-wrap: wrap;
        }
        .app-pagination .page-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 2.15rem;
            height: 2.15rem;
            padding: 0 0.65rem;
            font-size: 0.85rem;
            font-weight: 500;
            color: var(--slate-800, #1e293b);
            background: #ffffff;
            border: 1px solid var(--border-color, #e2e8f0);
            border-radius: 0.45rem;
            text-decoration: none;
            transition: all 0.15s ease;
            line-height: 1;
        }
        .app-pagination a.page-link:hover {
            background: var(--primary-50, #f0fdfa);
            border-color: var(--primary-500, #14b8a6);
            color: var(--primary-700, #0f766e);
        }
        .app-pagination .page-item.active .page-link {
            background: var(--primary-600, #0d9488);
            border-color: var(--primary-600, #0d9488);
            color: #ffffff;
            font-weight: 600;
            box-shadow: 0 1px 3px rgba(13, 148, 136, 0.25);
        }
        .app-pagination .page-item.disabled .page-link {
            color: #94a3b8;
            background: var(--slate-50, #f8fafc);
            border-color: var(--border-color, #e2e8f0);
            cursor: not-allowed;
            pointer-events: none;
        }
        .app-pagination .page-item.dots .page-link {
            border-color: transparent;
            background: transparent;
            color: var(--text-muted, #475569);
            cursor: default;
        }
    </style>

    <nav class="app-pagination-wrapper" role="navigation" aria-label="Pagination">
        <div class="app-pagination-info">
            @if (method_exists($paginator, 'firstItem') && method_exists($paginator, 'total'))
                Affichage de <strong>{{ $paginator->firstItem() }}</strong> à <strong>{{ $paginator->lastItem() }}</strong>
                sur <strong>{{ $paginator->total() }}</strong> résultats
            @else
                Page <strong>{{ $paginator->currentPage() }}</strong>
            @endif
        </div>

        <ul class="app-pagination">
            {{-- Lien Précédent --}}
            @if ($paginator->onFirstPage())
                <li class="page-item disabled" aria-disabled="true" aria-label="Précédent">
                    <span class="page-link">&lsaquo; Précédent</span>
                </li>
            @else
                <li class="page-item">
                    <a class="page-link" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Précédent">&lsaquo; Précédent</a>
                </li>
            @endif

            {{-- Éléments de pagination --}}
            @if (isset($elements) && is_array($elements))
                @foreach ($elements as $element)
                    {{-- Séparateur "..." --}}
                    @if (is_string($element))
                        <li class="page-item dots disabled" aria-disabled="true">
                            <span class="page-link">{{ $element }}</span>
                        </li>
                    @endif

                    {{-- Tableau de liens --}}
                    @if (is_array($element))
                        @foreach ($element as $page => $url)
                            @if ($page == $paginator->currentPage())
                                <li class="page-item active" aria-current="page">
                                    <span class="page-link">{{ $page }}</span>
                                </li>
                            @else
                                <li class="page-item">
                                    <a class="page-link" href="{{ $url }}">{{ $page }}</a>
                                </li>
                            @endif
                        @endforeach
                    @endif
                @endforeach
            @endif

            {{-- Lien Suivant --}}
            @if ($paginator->hasMorePages())
                <li class="page-item">
                    <a class="page-link" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Suivant">Suivant &rsaquo;</a>
                </li>
            @else
                <li class="page-item disabled" aria-disabled="true" aria-label="Suivant">
                    <span class="page-link">Suivant &rsaquo;</span>
                </li>
            @endif
        </ul>
    </nav>
@endif
