<style>
    .sfb-root {
        --sfb-surface: #ffffff;
        --sfb-surface-alt: #f8fafc;
        --sfb-surface-muted: #f1f5f9;
        --sfb-border: #e2e8f0;
        --sfb-border-strong: #cbd5e1;
        --sfb-text: #0f172a;
        --sfb-text-secondary: #334155;
        --sfb-text-muted: #64748b;
        --sfb-btn-bg: #ffffff;
        --sfb-btn-hover: #f1f5f9;
        --sfb-btn-text: #0f172a;
        --sfb-btn-border: #cbd5e1;
        --sfb-input-bg: #ffffff;
        --sfb-input-border: #cbd5e1;
        --sfb-primary: #2563eb;
        --sfb-primary-hover: #1d4ed8;
        --sfb-primary-soft: #eff6ff;
        --sfb-primary-soft-border: #93c5fd;
        --sfb-primary-soft-text: #1d4ed8;
        --sfb-success: #059669;
        --sfb-success-hover: #047857;
        --sfb-success-soft: #ecfdf5;
        --sfb-success-soft-border: #6ee7b7;
        --sfb-success-soft-text: #065f46;
        --sfb-warning: #d97706;
        --sfb-warning-soft: #fffbeb;
        --sfb-warning-soft-border: #fcd34d;
        --sfb-warning-soft-text: #92400e;
        --sfb-danger: #dc2626;
        --sfb-danger-soft: #fef2f2;
        --sfb-danger-soft-border: #fca5a5;
        --sfb-danger-soft-text: #991b1b;
        --sfb-shadow: 0 2px 10px rgba(15, 23, 42, 0.05);
        --sfb-shadow-modal: 0 24px 56px -12px rgba(15, 23, 42, 0.28);
        color: var(--sfb-text);
        min-width: 0;
    }

    .dark .sfb-root {
        --sfb-surface: #18181b;
        --sfb-surface-alt: #27272a;
        --sfb-surface-muted: #1f1f24;
        --sfb-border: rgba(255, 255, 255, 0.1);
        --sfb-border-strong: rgba(255, 255, 255, 0.2);
        --sfb-text: #f8fafc;
        --sfb-text-secondary: #e4e4e7;
        --sfb-text-muted: #a1a1aa;
        --sfb-btn-bg: #27272a;
        --sfb-btn-hover: #3f3f46;
        --sfb-btn-text: #f8fafc;
        --sfb-btn-border: rgba(255, 255, 255, 0.16);
        --sfb-input-bg: #09090b;
        --sfb-input-border: rgba(255, 255, 255, 0.16);
        --sfb-primary: #3b82f6;
        --sfb-primary-hover: #2563eb;
        --sfb-primary-soft: rgba(59, 130, 246, 0.16);
        --sfb-primary-soft-border: rgba(96, 165, 250, 0.42);
        --sfb-primary-soft-text: #93c5fd;
        --sfb-success: #10b981;
        --sfb-success-hover: #059669;
        --sfb-success-soft: rgba(16, 185, 129, 0.15);
        --sfb-success-soft-border: rgba(52, 211, 153, 0.4);
        --sfb-success-soft-text: #6ee7b7;
        --sfb-warning: #f59e0b;
        --sfb-warning-soft: rgba(245, 158, 11, 0.16);
        --sfb-warning-soft-border: rgba(251, 191, 36, 0.38);
        --sfb-warning-soft-text: #fcd34d;
        --sfb-danger: #ef4444;
        --sfb-danger-soft: rgba(239, 68, 68, 0.16);
        --sfb-danger-soft-border: rgba(248, 113, 113, 0.38);
        --sfb-danger-soft-text: #fca5a5;
        --sfb-shadow: 0 2px 12px rgba(0, 0, 0, 0.28);
        --sfb-shadow-modal: 0 25px 60px -12px rgba(0, 0, 0, 0.65);
    }

    .sfb-toolbar {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: flex-end;
        gap: 14px;
        background: var(--sfb-surface);
        padding: 16px 20px;
        border-radius: 16px;
        border: 1px solid var(--sfb-border);
        box-shadow: var(--sfb-shadow);
    }

    .sfb-toolbar-filters {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 12px;
    }

    .sfb-field-label {
        display: block;
        font-size: 0.78rem;
        font-weight: 700;
        color: var(--sfb-text-secondary);
        margin-bottom: 5px;
    }

    .sfb-input,
    .sfb-select {
        width: 100%;
        min-height: 40px;
        border: 1px solid var(--sfb-input-border);
        border-radius: 10px;
        padding: 8px 12px;
        font-size: 0.86rem;
        background: var(--sfb-input-bg);
        color: var(--sfb-text);
        transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }

    .sfb-select-auto {
        width: auto;
        min-width: 180px;
    }

    .sfb-input:focus-visible,
    .sfb-select:focus-visible,
    .sfb-btn:focus-visible,
    .sfb-tab:focus-visible,
    .sfb-pill:focus-visible,
    .sfb-item-card:focus-visible {
        outline: 2px solid var(--sfb-primary);
        outline-offset: 2px;
    }

    .sfb-kpis {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
    }

    .sfb-kpi {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 8px 13px;
        border-radius: 10px;
        font-size: 0.82rem;
        font-weight: 800;
        border: 1px solid transparent;
    }

    .sfb-kpi-success {
        background: var(--sfb-success-soft);
        color: var(--sfb-success-soft-text);
        border-color: var(--sfb-success-soft-border);
    }

    .sfb-kpi-warning {
        background: var(--sfb-warning-soft);
        color: var(--sfb-warning-soft-text);
        border-color: var(--sfb-warning-soft-border);
    }

    .sfb-kpi-danger {
        background: var(--sfb-danger-soft);
        color: var(--sfb-danger-soft-text);
        border-color: var(--sfb-danger-soft-border);
    }

    .sfb-kpi-primary {
        background: var(--sfb-primary-soft);
        color: var(--sfb-primary-soft-text);
        border-color: var(--sfb-primary-soft-border);
    }

    .sfb-empty-state {
        background: var(--sfb-surface);
        padding: 40px 24px;
        border-radius: 16px;
        border: 1px dashed var(--sfb-border-strong);
        text-align: center;
    }

    .sfb-station-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
        gap: 16px;
    }

    .sfb-station-card {
        background: var(--sfb-surface);
        border-radius: 16px;
        border: 2px solid var(--sfb-border);
        padding: 18px;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        gap: 14px;
        box-shadow: var(--sfb-shadow);
        transition: transform 0.15s ease, box-shadow 0.15s ease;
    }

    .sfb-station-card.is-available {
        border-color: var(--sfb-success);
    }

    .sfb-station-card.is-occupied {
        border-color: var(--sfb-warning);
    }

    .sfb-station-card.is-maintenance {
        border-color: var(--sfb-danger);
    }

    .sfb-station-title {
        font-size: 1.05rem;
        font-weight: 800;
        color: var(--sfb-text);
    }

    .sfb-station-meta {
        font-size: 0.78rem;
        color: var(--sfb-text-muted);
        margin-top: 2px;
    }

    .sfb-status-badge {
        padding: 4px 11px;
        border-radius: 999px;
        font-size: 0.74rem;
        font-weight: 800;
        border: 1px solid transparent;
        white-space: nowrap;
    }

    .sfb-visit-box {
        padding: 12px;
        border-radius: 12px;
        background: var(--sfb-surface-alt);
        border: 1px solid var(--sfb-border);
        display: flex;
        flex-direction: column;
        gap: 8px;
    }

    .sfb-service-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 8px;
        padding: 7px 10px;
        border-radius: 9px;
        background: var(--sfb-surface);
        border: 1px solid var(--sfb-border);
        font-size: 0.78rem;
    }

    .sfb-staff-chip {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        padding: 2px 8px;
        border-radius: 999px;
        font-size: 0.71rem;
        font-weight: 700;
        background: var(--sfb-surface-muted);
        color: var(--sfb-text-secondary);
        border: 1px solid var(--sfb-border);
        white-space: nowrap;
    }

    .sfb-staff-chip.is-missing {
        background: var(--sfb-warning-soft);
        color: var(--sfb-warning-soft-text);
        border-color: var(--sfb-warning-soft-border);
    }

    .sfb-retail-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 7px 10px;
        border-radius: 9px;
        background: var(--sfb-warning-soft);
        border: 1px solid var(--sfb-warning-soft-border);
        color: var(--sfb-warning-soft-text);
        font-size: 0.76rem;
    }

    .sfb-actions-grid {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
    }

    /* Buttons with explicit light & dark contrast */
    .sfb-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        min-height: 38px;
        padding: 8px 12px;
        border-radius: 10px;
        font-size: 0.8rem;
        font-weight: 700;
        line-height: 1.25;
        text-decoration: none;
        cursor: pointer;
        border: 1px solid transparent;
        transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease, transform 0.1s ease;
    }

    .sfb-btn:active {
        transform: translateY(1px);
    }

    .sfb-btn-xs {
        min-height: 28px;
        padding: 3px 9px;
        font-size: 0.72rem;
        border-radius: 7px;
    }

    .sfb-btn-flex {
        flex: 1 1 120px;
    }

    .sfb-btn-full {
        width: 100%;
    }

    .sfb-btn-primary {
        background: var(--sfb-primary);
        color: #ffffff;
        border-color: var(--sfb-primary);
    }

    .sfb-btn-primary:hover {
        background: var(--sfb-primary-hover);
        border-color: var(--sfb-primary-hover);
    }

    .sfb-btn-success {
        background: var(--sfb-success);
        color: #ffffff;
        border-color: var(--sfb-success);
    }

    .sfb-btn-success:hover {
        background: var(--sfb-success-hover);
        border-color: var(--sfb-success-hover);
    }

    .sfb-btn-secondary {
        background: var(--sfb-btn-bg);
        color: var(--sfb-btn-text);
        border-color: var(--sfb-btn-border);
    }

    .sfb-btn-secondary:hover {
        background: var(--sfb-btn-hover);
    }

    .sfb-btn-soft-primary {
        background: var(--sfb-primary-soft);
        color: var(--sfb-primary-soft-text);
        border-color: var(--sfb-primary-soft-border);
    }

    .sfb-btn-soft-primary:hover {
        filter: brightness(0.96);
    }

    .sfb-btn-soft-success {
        background: var(--sfb-success-soft);
        color: var(--sfb-success-soft-text);
        border-color: var(--sfb-success-soft-border);
    }

    .sfb-btn-soft-warning {
        background: var(--sfb-warning-soft);
        color: var(--sfb-warning-soft-text);
        border-color: var(--sfb-warning-soft-border);
    }

    .sfb-btn-ghost {
        background: transparent;
        color: var(--sfb-text-secondary);
        border-color: var(--sfb-border);
    }

    .sfb-btn-ghost:hover {
        background: var(--sfb-surface-muted);
        color: var(--sfb-text);
    }

    /* Modals */
    .sfb-modal-backdrop {
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.62);
        backdrop-filter: blur(4px);
        -webkit-backdrop-filter: blur(4px);
        z-index: 50;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 16px;
    }

    .sfb-modal-panel {
        background: var(--sfb-surface);
        color: var(--sfb-text);
        border: 1px solid var(--sfb-border);
        border-radius: 20px;
        max-height: 92vh;
        display: flex;
        flex-direction: column;
        overflow: hidden;
        box-shadow: var(--sfb-shadow-modal);
    }

    .sfb-modal-sm {
        width: min(460px, 100%);
    }

    .sfb-modal-md {
        width: min(880px, 100%);
    }

    .sfb-modal-lg {
        width: min(1020px, 100%);
    }

    .sfb-modal-header {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 12px;
        padding: 18px 22px;
        border-bottom: 1px solid var(--sfb-border);
        background: var(--sfb-surface);
    }

    .sfb-modal-title {
        margin: 0;
        font-size: 1.08rem;
        font-weight: 800;
        color: var(--sfb-text);
    }

    .sfb-modal-subtitle {
        margin: 4px 0 0;
        font-size: 0.8rem;
        color: var(--sfb-text-muted);
    }

    .sfb-modal-close {
        width: 36px;
        height: 36px;
        border-radius: 10px;
        border: 1px solid var(--sfb-border);
        background: var(--sfb-surface-alt);
        color: var(--sfb-text-secondary);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        flex-shrink: 0;
    }

    .sfb-modal-close:hover {
        background: var(--sfb-surface-muted);
        color: var(--sfb-text);
    }

    .sfb-modal-body {
        padding: 18px 22px;
        overflow-y: auto;
        flex: 1 1 auto;
    }

    .sfb-modal-footer {
        display: flex;
        justify-content: flex-end;
        align-items: center;
        gap: 10px;
        padding: 14px 22px;
        border-top: 1px solid var(--sfb-border);
        background: var(--sfb-surface-alt);
    }

    /* 2-Column POS Catalog Picker */
    .sfb-pos-layout {
        display: grid;
        grid-template-columns: minmax(0, 1fr) 295px;
        gap: 18px;
        align-items: start;
    }

    @media (max-width: 900px) {
        .sfb-pos-layout {
            grid-template-columns: 1fr;
        }
    }

    .sfb-pos-catalog {
        display: flex;
        flex-direction: column;
        gap: 14px;
        min-width: 0;
    }

    .sfb-meta-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
        gap: 10px;
        padding: 12px;
        border-radius: 14px;
        background: var(--sfb-surface-alt);
        border: 1px solid var(--sfb-border);
    }

    .sfb-tabs-bar {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
    }

    .sfb-tabs {
        display: inline-flex;
        flex-wrap: wrap;
        gap: 4px;
        padding: 4px;
        border-radius: 12px;
        background: var(--sfb-surface-muted);
        border: 1px solid var(--sfb-border);
    }

    .sfb-tab {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        min-height: 36px;
        padding: 6px 14px;
        border-radius: 9px;
        border: 0;
        background: transparent;
        color: var(--sfb-text-secondary);
        font-size: 0.82rem;
        font-weight: 700;
        cursor: pointer;
        transition: background-color 0.15s ease, color 0.15s ease;
    }

    .sfb-tab:hover {
        color: var(--sfb-text);
    }

    .sfb-tab.is-active {
        background: var(--sfb-surface);
        color: var(--sfb-primary-soft-text);
        box-shadow: 0 1px 4px rgba(15, 23, 42, 0.08);
    }

    .sfb-tab-count {
        padding: 1px 7px;
        border-radius: 999px;
        font-size: 0.72rem;
        background: var(--sfb-primary-soft);
        color: var(--sfb-primary-soft-text);
        font-weight: 800;
    }

    .sfb-search-box {
        position: relative;
        width: min(270px, 100%);
        flex: 1 1 200px;
    }

    .sfb-search-box svg {
        position: absolute;
        inset-inline-start: 11px;
        top: 50%;
        width: 16px;
        height: 16px;
        color: var(--sfb-text-muted);
        transform: translateY(-50%);
        pointer-events: none;
    }

    .sfb-search-box input {
        padding-inline-start: 34px;
    }

    .sfb-category-pills {
        display: flex;
        flex-wrap: nowrap;
        gap: 7px;
        overflow-x: auto;
        padding-bottom: 4px;
        scrollbar-width: thin;
    }

    .sfb-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        white-space: nowrap;
        min-height: 32px;
        padding: 5px 12px;
        border-radius: 999px;
        border: 1px solid var(--sfb-border-strong);
        background: var(--sfb-surface);
        color: var(--sfb-text-secondary);
        font-size: 0.76rem;
        font-weight: 700;
        cursor: pointer;
    }

    .sfb-pill:hover {
        background: var(--sfb-surface-muted);
        color: var(--sfb-text);
    }

    .sfb-pill.is-active {
        background: var(--sfb-primary);
        color: #ffffff;
        border-color: var(--sfb-primary);
    }

    .sfb-catalog-scroll {
        max-height: 410px;
        overflow-y: auto;
        padding-inline-end: 4px;
        display: flex;
        flex-direction: column;
        gap: 16px;
        scrollbar-width: thin;
    }

    .sfb-category-section {
        display: flex;
        flex-direction: column;
        gap: 9px;
    }

    .sfb-category-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 6px 10px;
        border-radius: 9px;
        background: var(--sfb-surface-alt);
        border: 1px solid var(--sfb-border);
        font-size: 0.8rem;
        font-weight: 800;
        color: var(--sfb-text);
    }

    .sfb-category-count {
        font-size: 0.72rem;
        font-weight: 700;
        color: var(--sfb-text-muted);
    }

    .sfb-item-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(190px, 1fr));
        gap: 9px;
    }

    .sfb-item-card {
        text-align: start;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        gap: 8px;
        padding: 11px 12px;
        border-radius: 12px;
        border: 1.5px solid var(--sfb-border);
        background: var(--sfb-surface);
        color: var(--sfb-text);
        cursor: pointer;
        transition: border-color 0.14s ease, background-color 0.14s ease, box-shadow 0.14s ease;
    }

    .sfb-item-card:hover {
        border-color: var(--sfb-primary-soft-border);
        background: var(--sfb-surface-alt);
    }

    .sfb-item-card.is-selected {
        border-color: var(--sfb-primary);
        background: var(--sfb-primary-soft);
        box-shadow: 0 0 0 1px var(--sfb-primary);
    }

    .sfb-item-card.is-retail-active {
        border-color: var(--sfb-success);
        background: var(--sfb-success-soft);
        box-shadow: 0 0 0 1px var(--sfb-success);
    }

    .sfb-item-top {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 8px;
    }

    .sfb-item-name {
        font-size: 0.84rem;
        font-weight: 800;
        color: var(--sfb-text);
        line-height: 1.35;
    }

    .sfb-check-circle {
        width: 20px;
        height: 20px;
        border-radius: 999px;
        border: 1.5px solid var(--sfb-border-strong);
        background: var(--sfb-surface);
        color: #ffffff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .sfb-item-card.is-selected .sfb-check-circle {
        background: var(--sfb-primary);
        border-color: var(--sfb-primary);
    }

    .sfb-item-bottom {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 6px;
        font-size: 0.76rem;
    }

    .sfb-price-tag {
        font-weight: 800;
        color: var(--sfb-primary-soft-text);
    }

    .sfb-duration-tag {
        color: var(--sfb-text-muted);
        font-weight: 600;
    }

    .sfb-stepper {
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }

    .sfb-stepper-btn {
        width: 28px;
        height: 28px;
        border-radius: 8px;
        border: 1px solid var(--sfb-btn-border);
        background: var(--sfb-btn-bg);
        color: var(--sfb-btn-text);
        font-size: 0.9rem;
        font-weight: 800;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
    }

    .sfb-stepper-btn:hover {
        background: var(--sfb-btn-hover);
    }

    .sfb-stepper-btn.is-plus {
        background: var(--sfb-success);
        border-color: var(--sfb-success);
        color: #ffffff;
    }

    .sfb-stepper-val {
        min-width: 20px;
        text-align: center;
        font-size: 0.82rem;
        font-weight: 800;
        color: var(--sfb-text);
    }

    .sfb-cart-panel {
        border-radius: 16px;
        background: var(--sfb-surface-alt);
        border: 1px solid var(--sfb-border);
        padding: 14px;
        display: flex;
        flex-direction: column;
        gap: 12px;
        position: sticky;
        top: 0;
    }

    .sfb-cart-list {
        max-height: 250px;
        overflow-y: auto;
        display: flex;
        flex-direction: column;
        gap: 7px;
    }

    .sfb-cart-item {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        padding: 8px 10px;
        border-radius: 10px;
        background: var(--sfb-surface);
        border: 1px solid var(--sfb-border);
        font-size: 0.78rem;
    }

    .sfb-cart-remove {
        width: 24px;
        height: 24px;
        border-radius: 7px;
        border: 1px solid var(--sfb-border);
        background: var(--sfb-surface-alt);
        color: var(--sfb-danger);
        font-weight: 800;
        cursor: pointer;
        flex-shrink: 0;
    }

    .sfb-cart-totals {
        padding-top: 10px;
        border-top: 1px dashed var(--sfb-border-strong);
        display: flex;
        flex-direction: column;
        gap: 5px;
        font-size: 0.82rem;
    }

    .sfb-cart-total-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    @media (prefers-reduced-motion: reduce) {
        .sfb-station-card,
        .sfb-btn,
        .sfb-item-card,
        .sfb-tab {
            transition: none;
        }
    }
</style>
