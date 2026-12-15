<style>
    :root {
      color-scheme: light;
      --orange: #f97316;
      --orange-dark: #ea580c;
      --orange-soft: #fff7ed;
      --orange-pale: #ffedd5;
      --ink: #252525;
      --muted: #8b8b8b;
      --line: #efefef;
      --canvas: #fafafa;
      --white: #fff;
      --green: #15966a;
      --red: #dc5656;
      --shadow: 0 12px 35px rgba(34, 34, 34, .06);
      font-family: "Plus Jakarta Sans", "Be Vietnam Pro", Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
    }

    * {
      box-sizing: border-box;
    }

    body {
      margin: 0;
      background: var(--canvas);
      color: var(--ink);
      min-width: 320px;
    }

    button,
    input,
    select {
      font: inherit;
    }

    button {
      cursor: pointer;
    }

    .admin-layout {
      min-height: 100vh;
    }

    .sidebar {
      position: fixed;
      inset: 0 auto 0 0;
      z-index: 50;
      display: flex;
      flex-direction: column;
      width: 260px;
      padding: 24px 16px 20px;
      background: var(--white);
      border-right: 1px solid var(--line);
      overflow-y: auto;
      overflow-x: auto;
      scrollbar-width: thin;
      scrollbar-color: rgba(0, 0, 0, 0.18) transparent;
    }

    .sidebar::-webkit-scrollbar {
      width: 6px;
      height: 6px;
    }

    .sidebar::-webkit-scrollbar-thumb {
      background: rgba(0, 0, 0, 0.18);
      border-radius: 999px;
    }

    .sidebar::-webkit-scrollbar-track {
      background: transparent;
    }

    .sidebar-resizer {
      position: fixed;
      top: 0;
      bottom: 0;
      left: 260px;
      width: 10px;
      margin-left: -5px;
      cursor: col-resize;
      background: transparent;
      z-index: 60;
      user-select: none;
      touch-action: none;
      display: block;
      transition: background 0.15s ease;
    }

    .sidebar-resizer::after {
      content: "";
      position: absolute;
      top: 50%;
      left: 50%;
      transform: translate(-50%, -50%);
      width: 3px;
      height: 32px;
      border-radius: 99px;
      background: #cbd5e1;
      opacity: 0.7;
      transition: all 0.2s ease;
    }

    .sidebar-resizer:hover::after,
    .sidebar-resizer.is-dragging::after {
      opacity: 1;
      height: 56px;
      background: var(--orange);
      box-shadow: 0 0 8px rgba(249, 115, 22, 0.5);
    }

    .sidebar-resizer:hover,
    .sidebar-resizer.is-dragging {
      background: rgba(249, 115, 22, 0.12);
    }

    body.is-resizing-sidebar,
    body.is-resizing-sidebar * {
      cursor: col-resize !important;
      user-select: none !important;
    }

    .sidebar-header-row {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
      padding: 0 4px 20px;
    }

    .sidebar-header-row .brand {
      padding: 0;
    }

    .sidebar-close-btn {
      display: none;
      width: 34px;
      height: 34px;
      border-radius: 8px;
      border: 1px solid var(--line);
      background: #f8fafc;
      color: var(--ink);
      align-items: center;
      justify-content: center;
      cursor: pointer;
      transition: all 0.2s ease;
      padding: 0;
      flex-shrink: 0;
    }

    .sidebar-close-btn:hover {
      background: #fee2e2;
      color: #dc2626;
      border-color: #fca5a5;
    }

    .brand {
      display: flex;
      align-items: center;
      gap: 11px;
      padding: 0 9px 31px;
      color: var(--ink);
      text-decoration: none;
    }

    .brand-mark {
      display: grid;
      width: 40px;
      height: 40px;
      place-items: center;
      border-radius: 13px;
      color: #fff;
      background: var(--orange);
      font-size: 19px;
      font-weight: 900;
      box-shadow: 0 6px 14px rgba(249, 115, 22, .22);
    }

    .brand-name {
      font-size: 16px;
      font-weight: 800;
      letter-spacing: -.5px;
    }

    .brand-name small {
      display: block;
      margin-top: 2px;
      color: var(--muted);
      font-size: 10px;
      font-weight: 600;
      letter-spacing: 1.25px;
    }

    .nav-label {
      margin: 9px 10px 11px;
      color: #a4a4a4;
      font-size: 10px;
      font-weight: 800;
      letter-spacing: 1.35px;
      text-transform: uppercase;
    }

    .nav-list {
      display: grid;
      gap: 5px;
    }

    .nav-item {
      display: flex;
      align-items: center;
      gap: 13px;
      width: 100%;
      padding: 11px 12px;
      border: 0;
      border-radius: 10px;
      background: transparent;
      color: #777;
      text-align: left;
      font-size: 13px;
      font-weight: 650;
      transition: background .16s ease, color .16s ease;
    }

    .nav-item:hover {
      background: #fafafa;
      color: var(--ink);
    }

    .nav-item.active {
      background: var(--orange-pale);
      color: var(--orange-dark);
    }

    .nav-item svg {
      width: 18px;
      height: 18px;
      flex: 0 0 auto;
    }

    .sidebar-bottom {
      margin-top: auto;
    }

    .sidebar-link {
      display: flex;
      align-items: center;
      gap: 10px;
      margin: 13px 3px 0;
      padding: 9px;
      color: #777;
      text-decoration: none;
      font-size: 12px;
      font-weight: 650;
    }

    .sidebar-link:hover {
      color: var(--orange-dark);
    }

    .sidebar-link svg {
      width: 17px;
      height: 17px;
    }

    .main {
      min-height: 100vh;
      margin-left: 256px;
    }

    .topbar {
      position: sticky;
      top: 0;
      z-index: 10;
      display: flex;
      min-height: 76px;
      align-items: center;
      justify-content: space-between;
      gap: 20px;
      padding: 13px 38px;
      border-bottom: 1px solid var(--line);
      background: rgba(255, 255, 255, .94);
      backdrop-filter: blur(12px);
    }

    .topbar-left,
    .topbar-right,
    .admin-profile,
    .search-form {
      display: flex;
      align-items: center;
    }

    .topbar-left {
      gap: 13px;
    }

    .topbar-right {
      gap: 18px;
    }

    .mobile-menu {
      display: none;
      width: 38px;
      height: 38px;
      align-items: center;
      justify-content: center;
      border: 1px solid var(--line);
      border-radius: 10px;
      background: #fff;
      color: #555;
    }

    .mobile-menu svg {
      width: 18px;
      height: 18px;
    }

    .mobile-menu {
      transition: border-color .2s ease, color .2s ease, background .2s ease, transform .2s ease;
    }

    .mobile-menu:hover {
      border-color: #ffd1b0;
      background: #fff8f2;
      color: var(--orange-dark);
    }

    .crumb {
      color: #a0a0a0;
      font-size: 12px;
    }

    .crumb strong {
      color: #444;
      font-weight: 700;
    }

    .top-search {
      display: flex;
      width: min(390px, 36vw);
      height: 41px;
      overflow: hidden;
      border: 1px solid #eaeaea;
      border-radius: 9px;
      background: #fff;
    }

    .top-search:focus-within {
      border-color: #fdba74;
      box-shadow: 0 0 0 3px rgba(249, 115, 22, .08);
    }

    .top-search input {
      width: 100%;
      min-width: 0;
      padding: 0 12px;
      outline: 0;
      border: 0;
      background: transparent;
      color: var(--ink);
      font-size: 12px;
    }

    .top-search input::placeholder {
      color: #aaa;
    }

    .search-button,
    .primary-button {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      border: 0;
      border-radius: 9px;
      background: var(--orange);
      color: white;
      font-size: 12px;
      font-weight: 750;
      transition: background .16s ease, transform .16s ease, box-shadow .16s ease;
    }

    .search-button {
      margin: 4px;
      padding: 0 13px;
      white-space: nowrap;
    }

    .search-button:hover,
    .primary-button:hover {
      background: var(--orange-dark);
      box-shadow: 0 5px 13px rgba(249, 115, 22, .2);
    }

    .search-button:active,
    .primary-button:active {
      transform: translateY(1px);
    }

    .search-button svg,
    .primary-button svg {
      width: 15px;
      height: 15px;
    }

    .profile-divider {
      width: 1px;
      height: 30px;
      background: var(--line);
    }

    .admin-profile {
      gap: 10px;
    }

    .avatar {
      display: grid;
      width: 37px;
      height: 37px;
      place-items: center;
      border-radius: 50%;
      background: #ffedd5;
      color: #c65a0a;
      font-size: 12px;
      font-weight: 800;
    }

    .profile-copy strong {
      display: block;
      font-size: 12px;
    }

    .profile-copy span {
      display: block;
      margin-top: 3px;
      color: var(--muted);
      font-size: 10px;
    }

    .logout-button {
      padding: 8px 10px;
      border: 1px solid var(--line);
      border-radius: 8px;
      background: #fff;
      color: #777;
      font-size: 10px;
      font-weight: 700;
    }

    .logout-button:hover {
      border-color: #ffd1b0;
      color: var(--orange-dark);
    }

    /* ===== ADMIN NOTIFICATIONS SYSTEM ===== */
    .notif-wrapper {
      position: relative;
      display: flex;
      align-items: center;
    }

    .notif-bell-btn {
      position: relative;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 40px;
      height: 40px;
      border: 1px solid var(--line);
      border-radius: 10px;
      background: #fff;
      color: #555;
      cursor: pointer;
      transition: all .2s ease;
    }

    .notif-bell-btn:hover,
    .notif-bell-btn[aria-expanded="true"] {
      border-color: #ffd1b0;
      background: var(--orange-pale);
      color: var(--orange-dark);
    }

    .notif-bell-btn svg {
      width: 19px;
      height: 19px;
    }

    .notif-bell-badge {
      position: absolute;
      top: -4px;
      right: -4px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      min-width: 18px;
      height: 18px;
      padding: 0 4px;
      border: 2px solid #fff;
      border-radius: 999px;
      background: #e11d48;
      color: #fff;
      font-size: 10px;
      font-weight: 800;
      line-height: 1;
      animation: bell-bounce .4s ease-out;
    }

    @keyframes bell-bounce {
      0% {
        transform: scale(0.3);
      }

      70% {
        transform: scale(1.2);
      }

      100% {
        transform: scale(1);
      }
    }

    .notif-dropdown {
      position: absolute;
      top: calc(100% + 10px);
      right: 0;
      z-index: 1000;
      width: 360px;
      max-width: 90vw;
      border: 1px solid #fed7aa;
      border-radius: 16px;
      background: #fff;
      box-shadow: 0 12px 36px rgba(15, 23, 42, .14), 0 2px 8px rgba(15, 23, 42, .06);
      overflow: hidden;
      animation: notif-slide-down .2s ease-out;
    }

    .notif-dropdown[hidden] {
      display: none;
    }

    @keyframes notif-slide-down {
      from {
        opacity: 0;
        transform: translateY(-8px);
      }

      to {
        opacity: 1;
        transform: translateY(0);
      }
    }

    .notif-dropdown-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 13px 16px;
      border-bottom: 1px solid #f1f5f9;
      background: #fff7ed;
    }

    .notif-dropdown-title {
      margin: 0;
      color: #1e293b;
      font-size: 13.5px;
      font-weight: 750;
      display: inline-block;
      margin-right: 6px;
    }

    .notif-unread-tag {
      display: inline-block;
      padding: 2px 7px;
      border-radius: 10px;
      background: #ffedd5;
      color: var(--orange-dark);
      font-size: 11px;
      font-weight: 700;
    }

    .notif-mark-all-btn {
      padding: 4px 8px;
      border: 0;
      background: transparent;
      color: #64748b;
      font-size: 11px;
      font-weight: 600;
      cursor: pointer;
      text-decoration: underline;
      transition: color .15s ease;
    }

    .notif-mark-all-btn:hover {
      color: var(--orange-dark);
    }

    .notif-list {
      max-height: 380px;
      overflow-y: auto;
      overscroll-behavior: contain;
    }

    .notif-empty {
      padding: 36px 16px;
      text-align: center;
      color: #94a3b8;
      font-size: 12.5px;
    }

    .notif-item {
      display: flex;
      align-items: flex-start;
      gap: 12px;
      padding: 12px 16px;
      border-bottom: 1px solid #f8fafc;
      background: #fff;
      cursor: pointer;
      transition: background .15s ease;
      text-align: left;
      width: 100%;
      border-left: 3px solid transparent;
      box-sizing: border-box;
    }

    .notif-item:hover {
      background: #fafafa;
    }

    .notif-item.unread {
      background: #fffaf5;
      border-left-color: var(--orange);
    }

    .notif-icon {
      flex: 0 0 34px;
      height: 34px;
      border-radius: 9px;
      display: grid;
      place-items: center;
      background: #ffedd5;
      color: #c65a0a;
      font-size: 15px;
    }

    .notif-icon.order {
      background: #ffedd5;
      color: #ea580c;
    }

    .notif-icon.review {
      background: #fef08a;
      color: #a16207;
    }

    .notif-item-body {
      flex: 1;
      min-width: 0;
    }

    .notif-item-top {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 6px;
      margin-bottom: 3px;
    }

    .notif-item-title {
      font-size: 12px;
      font-weight: 750;
      color: #0f172a;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .notif-item-time {
      font-size: 10.5px;
      color: #94a3b8;
      white-space: nowrap;
    }

    .notif-item-text {
      margin: 0;
      font-size: 11.5px;
      line-height: 1.4;
      color: #475569;
      display: -webkit-box;
      -webkit-line-clamp: 2;
      -webkit-box-orient: vertical;
      overflow: hidden;
    }

    .nav-badge-orders {
      background: #ef4444;
      color: #fff;
      font-weight: 800;
      animation: pulse-badge 2s infinite ease-in-out;
    }

    @keyframes pulse-badge {

      0%,
      100% {
        transform: scale(1);
        opacity: 1;
      }

      50% {
        transform: scale(1.08);
        opacity: 0.88;
      }
    }

    /* Order Toast Card */
    .order-toast-card {
      display: flex;
      align-items: flex-start;
      gap: 12px;
      width: 350px;
      max-width: calc(100vw - 32px);
      padding: 14px 16px;
      border: 1.5px solid #fb923c;
      border-radius: 14px;
      background: #ffffff;
      color: #1e293b;
      box-shadow: 0 10px 30px rgba(234, 88, 12, .22), 0 3px 10px rgba(0, 0, 0, .08);
      animation: toast-in .24s cubic-bezier(0.16, 1, 0.3, 1);
      position: relative;
    }

    .order-toast-card .order-toast-icon {
      flex: 0 0 36px;
      height: 36px;
      border-radius: 10px;
      display: grid;
      place-items: center;
      background: #ffedd5;
      color: #ea580c;
      font-size: 18px;
    }

    .order-toast-card .order-toast-body {
      flex: 1;
      min-width: 0;
    }

    .order-toast-card .order-toast-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 6px;
      margin-bottom: 3px;
    }

    .order-toast-card .order-toast-title {
      font-size: 13px;
      font-weight: 800;
      color: #ea580c;
    }

    .order-toast-card .order-toast-badge {
      padding: 1px 6px;
      border-radius: 6px;
      background: #fee2e2;
      color: #dc2626;
      font-size: 9.5px;
      font-weight: 800;
      text-transform: uppercase;
      letter-spacing: .5px;
    }

    .order-toast-card .order-toast-detail {
      font-size: 12px;
      line-height: 1.4;
      color: #334155;
      margin-bottom: 8px;
    }

    .order-toast-card .order-toast-total {
      font-weight: 800;
      color: #ea580c;
    }

    .order-toast-card .order-toast-action {
      display: inline-flex;
      align-items: center;
      gap: 4px;
      padding: 6px 12px;
      border: 0;
      border-radius: 7px;
      background: #ea580c;
      color: #fff;
      font-size: 11px;
      font-weight: 700;
      cursor: pointer;
      transition: background .15s ease;
    }

    .order-toast-card .order-toast-action:hover {
      background: #c65a0a;
    }

    .order-toast-card .order-toast-close {
      position: absolute;
      top: 10px;
      right: 10px;
      width: 20px;
      height: 20px;
      border: 0;
      background: transparent;
      color: #94a3b8;
      cursor: pointer;
      display: grid;
      place-items: center;
      font-size: 16px;
      border-radius: 4px;
      line-height: 1;
    }

    .order-toast-card .order-toast-close:hover {
      color: #0f172a;
      background: #f1f5f9;
    }

    .content {
      width: min(100%, 1450px);
      margin: 0 auto;
      padding: 34px 38px 48px;
    }

    .page-heading {
      display: flex;
      align-items: flex-end;
      justify-content: space-between;
      gap: 20px;
      margin-bottom: 25px;
    }

    .eyebrow {
      margin: 0 0 7px;
      color: var(--orange-dark);
      font-size: 10px;
      font-weight: 800;
      letter-spacing: 1.3px;
      text-transform: uppercase;
    }

    h1 {
      margin: 0;
      font-size: clamp(22px, 2.4vw, 29px);
      font-weight: 800;
      letter-spacing: -1px;
    }

    .page-description {
      margin: 7px 0 0;
      color: var(--muted);
      font-size: 12px;
    }

    .primary-button {
      min-height: 41px;
      padding: 0 15px;
      white-space: nowrap;
    }

    .date-label {
      margin-top: 9px;
      color: #aaa;
      font-size: 10px;
    }

    .stats-grid {
      display: grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      gap: 18px;
      margin-bottom: 28px;
    }

    .stat-card {
      min-width: 0;
      padding: 20px 22px;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      background: #ffffff;
      box-shadow: 0 4px 18px rgba(0, 0, 0, 0.03), 0 1px 3px rgba(0, 0, 0, 0.02);
      transition: all .2s ease;
      position: relative;
      overflow: hidden;
    }

    .stat-card:hover {
      transform: translateY(-2px);
      box-shadow: 0 10px 25px rgba(249, 115, 22, 0.08);
      border-color: #fdba74;
    }

    .stat-top {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
    }

    .stat-label {
      color: #64748b;
      font-size: 12px;
      font-weight: 700;
      letter-spacing: -0.1px;
    }

    .stat-icon {
      display: grid;
      width: 40px;
      height: 40px;
      place-items: center;
      border-radius: 12px;
      background: linear-gradient(135deg, #fff7ed 0%, #ffedd5 100%);
      color: var(--orange);
      border: 1px solid #fed7aa;
    }

    .stat-icon svg {
      width: 20px;
      height: 20px;
    }

    .stat-value {
      display: block;
      margin-top: 14px;
      font-size: 26px;
      font-weight: 850;
      color: #0f172a;
      letter-spacing: -0.8px;
    }

    .stat-note {
      display: block;
      margin-top: 6px;
      color: #94a3b8;
      font-size: 11px;
      font-weight: 550;
    }

    .stat-note .positive {
      color: #16a34a;
      font-weight: 750;
    }

    .table-panel {
      overflow: hidden;
      border: 1px solid #e2e8f0;
      border-radius: 18px;
      background: #ffffff;
      box-shadow: 0 4px 18px rgba(0, 0, 0, 0.03), 0 1px 3px rgba(0, 0, 0, 0.02);
    }

    .panel-heading {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 16px;
      padding: 20px 21px 16px;
    }

    .panel-title {
      margin: 0;
      font-size: 15px;
      font-weight: 800;
      letter-spacing: -.25px;
    }

    .panel-subtitle {
      margin: 5px 0 0;
      color: #a0a0a0;
      font-size: 10px;
    }

    .panel-filters {
      display: flex;
      align-items: center;
      gap: 9px;
    }

    .sr-only {
      position: absolute;
      width: 1px;
      height: 1px;
      padding: 0;
      margin: -1px;
      overflow: hidden;
      clip: rect(0, 0, 0, 0);
      white-space: nowrap;
      border: 0;
    }

    .filter-select {
      min-width: 144px;
      height: 36px;
      padding: 0 10px;
      border: 1px solid #eaeaea;
      border-radius: 8px;
      outline: 0;
      background: white;
      color: #686868;
      font-size: 11px;
    }

    .filter-select:focus {
      border-color: #fdba74;
    }

    .table-wrap {
      width: 100%;
      overflow-x: auto;
    }

    table {
      width: 100%;
      border-collapse: collapse;
      text-align: left;
    }

    thead {
      background: #fafafa;
    }

    th {
      padding: 11px 17px;
      color: #999;
      font-size: 9px;
      font-weight: 800;
      letter-spacing: .75px;
      text-transform: uppercase;
      white-space: nowrap;
    }

    td {
      padding: 13px 17px;
      border-top: 1px solid #f2f2f2;
      color: #666;
      font-size: 11px;
      white-space: nowrap;
    }

    tbody tr {
      transition: background .15s ease;
    }

    tbody tr:hover {
      background: #fffaf6;
    }

    td:first-child {
      color: #383838;
      font-weight: 700;
    }

    .cell-sub {
      display: block;
      margin-top: 4px;
      color: #aaa;
      font-size: 9px;
      font-weight: 500;
    }

    .status-badge {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 5px 9px;
      border-radius: 30px;
      font-size: 9px;
      font-weight: 750;
    }

    .status-badge::before {
      width: 5px;
      height: 5px;
      border-radius: 50%;
      background: currentColor;
      content: "";
    }

    .status-active,
    .status-delivered {
      background: #eaf8f1;
      color: #16835d;
    }

    .status-processing,
    .status-preparing {
      background: #fff4e7;
      color: #d97706;
    }

    .status-shipping {
      background: #eff6ff;
      color: #3974c6;
    }

    .status-inactive,
    .status-cancelled,
    .status-blocked,
    .status-unavailable {
      background: #f5f5f5;
      color: #888;
    }

    .row-actions {
      display: flex;
      justify-content: flex-end;
      gap: 6px;
    }

    .action-button {
      display: inline-flex;
      align-items: center;
      gap: 5px;
      padding: 6px 8px;
      border: 0;
      border-radius: 7px;
      background: var(--orange-soft);
      color: var(--orange-dark);
      font-size: 10px;
      font-weight: 750;
    }

    .action-button:hover {
      background: var(--orange-pale);
    }

    .action-button.delete {
      background: #fff1f1;
      color: var(--red);
    }

    .action-button.delete:hover {
      background: #ffe4e4;
    }

    .action-button svg {
      width: 13px;
      height: 13px;
    }

    .empty-state {
      padding: 42px 18px;
      text-align: center;
      color: #999;
      font-size: 12px;
    }

    .table-footer {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      padding: 14px 19px;
      border-top: 1px solid #f1f1f1;
    }

    .result-count {
      color: #999;
      font-size: 10px;
    }

    .pagination {
      display: flex;
      align-items: center;
      gap: 5px;
    }

    .page-button {
      display: grid;
      min-width: 29px;
      height: 29px;
      place-items: center;
      padding: 0 7px;
      border: 1px solid transparent;
      border-radius: 7px;
      background: transparent;
      color: #777;
      font-size: 10px;
    }

    .page-button:hover:not(:disabled) {
      border-color: #eee;
    }

    .page-button.current {
      border-color: var(--orange);
      background: var(--orange);
      color: #fff;
      font-weight: 800;
    }

    .page-button:disabled {
      cursor: not-allowed;
      opacity: .4;
    }

    .pagination-ellipsis {
      padding: 0 2px;
      color: #aaa;
      font-size: 10px;
    }

    .mobile-backdrop {
      display: none;
    }

    dialog {
      width: min(460px, calc(100vw - 32px));
      max-height: min(90vh, 720px);
      padding: 0;
      overflow: auto;
      border: 0;
      border-radius: 16px;
      background: #fff;
      box-shadow: 0 25px 80px rgba(0, 0, 0, .2);
    }

    dialog::backdrop {
      background: rgba(25, 25, 25, .42);
      backdrop-filter: blur(3px);
    }

    .modal-head {
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      padding: 21px 22px 15px;
      border-bottom: 1px solid #f0f0f0;
    }

    .modal-head h2 {
      margin: 0;
      font-size: 17px;
      letter-spacing: -.4px;
    }

    .modal-head p {
      margin: 5px 0 0;
      color: #999;
      font-size: 11px;
    }

    .modal-close {
      display: grid;
      width: 30px;
      height: 30px;
      place-items: center;
      border: 0;
      border-radius: 8px;
      background: #f7f7f7;
      color: #777;
      font-size: 18px;
    }

    .modal-form {
      padding: 17px 22px 21px;
    }

    .form-fields {
      display: grid;
      gap: 13px;
    }

    .field label {
      display: block;
      margin-bottom: 6px;
      color: #555;
      font-size: 11px;
      font-weight: 700;
    }

    .field input,
    .field select {
      width: 100%;
      height: 39px;
      padding: 0 11px;
      border: 1px solid #e7e7e7;
      border-radius: 8px;
      outline: 0;
      background: #fff;
      color: #444;
      font-size: 12px;
    }

    .field input:focus,
    .field select:focus {
      border-color: #fdba74;
      box-shadow: 0 0 0 3px rgba(249, 115, 22, .08);
    }

    .toppings-editor-box {
      margin-top: 4px;
      padding: 15px 16px;
      border: 1.5px solid #fed7aa;
      border-radius: 14px;
      background: #fffaf5;
      transition: border-color 0.18s ease, box-shadow 0.18s ease;
    }

    .toppings-editor-box:hover {
      box-shadow: 0 6px 18px rgba(15, 23, 42, 0.04);
    }

    .toppings-editor-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      margin-bottom: 5px;
    }

    .toppings-editor-header strong {
      font-size: 13px;
      color: #9a3412;
      font-weight: 800;
    }

    .toppings-editor-sub {
      margin: 0 0 11px;
      font-size: 11.5px;
      color: #64748b;
      line-height: 1.45;
    }

    .btn-add-topping {
      padding: 5px 12px;
      border: 1px dashed #ea580c;
      border-radius: 8px;
      background: #fff;
      color: #ea580c;
      font-size: 11.5px;
      font-weight: 700;
      cursor: pointer;
      white-space: nowrap;
      transition: all .18s ease;
    }

    .btn-add-topping:hover {
      background: #ea580c;
      color: #fff !important;
      transform: translateY(-1px);
      box-shadow: 0 4px 10px rgba(234, 88, 12, 0.2);
    }

    .toppings-rows-list {
      display: grid;
      gap: 8px;
    }

    .size-form-row,
    .topping-form-row {
      display: grid !important;
      grid-template-columns: minmax(0, 1fr) 128px 34px !important;
      gap: 8px !important;
      align-items: center !important;
      width: 100%;
    }

    .attr-form-row {
      display: grid !important;
      grid-template-columns: minmax(110px, 150px) minmax(0, 1fr) 34px !important;
      gap: 8px !important;
      align-items: center !important;
      width: 100%;
    }

    .gallery-form-row {
      display: grid !important;
      grid-template-columns: 44px minmax(0, 1fr) auto 34px !important;
      gap: 8px !important;
      align-items: center !important;
      width: 100%;
    }

    .gallery-thumb-mini {
      width: 44px;
      height: 36px;
      border-radius: 7px;
      object-fit: cover;
      border: 1px solid #cbd5e1;
      background: #f8fafc;
      display: block;
    }

    .gallery-primary-btn {
      height: 32px;
      padding: 0 9px;
      border: 1px solid #cbd5e1;
      border-radius: 7px;
      background: #fff;
      color: #475569;
      font-size: 11px;
      font-weight: 700;
      cursor: pointer;
      white-space: nowrap;
      transition: all .15s ease;
    }

    .gallery-primary-btn:hover {
      border-color: #ea580c;
      color: #ea580c;
      background: #fff7ed;
    }

    .gallery-primary-btn:active {
      border-color: #c2410c;
      color: #ffffff;
      background: #ea580c;
      transform: scale(0.96);
    }

    .size-form-row input,
    .topping-form-row input,
    .attr-form-row input,
    .gallery-form-row input {
      width: 100% !important;
      min-width: 0 !important;
      box-sizing: border-box !important;
      height: 36px !important;
      padding: 0 11px !important;
      font-size: 12.5px !important;
      color: #1e293b !important;
      border: 1.5px solid #e2e8f0 !important;
      border-radius: 8px !important;
      background: #fff !important;
      outline: none !important;
      transition: border-color .16s ease, box-shadow .16s ease !important;
    }

    .size-form-row input:focus,
    .topping-form-row input:focus,
    .attr-form-row input:focus,
    .gallery-form-row input:focus {
      border-color: #f97316 !important;
      box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.12) !important;
    }

    .topping-price-wrap {
      position: relative;
      display: flex;
      align-items: center;
      width: 100%;
      min-width: 0;
    }

    .topping-price-wrap input {
      width: 100% !important;
      min-width: 0 !important;
      padding-right: 26px !important;
      font-variant-numeric: tabular-nums;
    }

    .topping-price-wrap span {
      position: absolute;
      right: 9px;
      font-size: 11.5px;
      font-weight: 700;
      color: #94a3b8;
      pointer-events: none;
    }

    .topping-del-btn {
      width: 34px;
      height: 34px;
      border: 1px solid #fecdd3;
      border-radius: 8px;
      background: #fff;
      color: #e11d48;
      cursor: pointer;
      display: grid;
      place-items: center;
      font-size: 13px;
      font-weight: 700;
      flex-shrink: 0;
      transition: all .16s ease;
    }

    .topping-del-btn:hover {
      background: #ffe4e6;
      border-color: #fda4af;
      color: #be123c;
      transform: translateY(-1px);
    }

    .topping-del-btn:active {
      background: #e11d48;
      border-color: #be123c;
      color: #ffffff;
      transform: scale(0.92);
    }

    .btn-add-topping:hover {
      background: #fff7ed;
      border-color: #f97316;
      color: #c2410c;
    }

    .btn-add-topping:active {
      background: #ffedd5;
      border-color: #ea580c;
      color: #9a3412;
      transform: scale(0.98);
    }

    .modal-actions {
      display: flex;
      justify-content: flex-end;
      gap: 8px;
      margin-top: 21px;
    }

    .secondary-button {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 6px;
      min-height: 38px;
      padding: 0 13px;
      border: 1px solid #e9e9e9;
      border-radius: 8px;
      background: #fff;
      color: #666;
      font-size: 11px;
      font-weight: 700;
      line-height: 1.2;
      white-space: nowrap;
    }

    .modal-actions .primary-button {
      min-height: 38px;
    }

    #toast-container {
      position: fixed;
      right: 20px;
      top: 20px;
      z-index: 100000;
      display: grid;
      gap: 8px;
    }

    .toast {
      padding: 12px 16px;
      border-radius: 9px;
      background: #252525;
      color: #fff;
      box-shadow: var(--shadow);
      font-size: 12px;
      animation: toast-in .2s ease-out;
    }

    .toast.error {
      background: #b83d3d;
    }

    @keyframes toast-in {
      from {
        opacity: 0;
        transform: translateY(8px);
      }

      to {
        opacity: 1;
        transform: translateY(0);
      }
    }

    @media (max-width: 1023px) and (min-width: 821px) {
      .sidebar {
        width: 250px;
        transform: translateX(0);
        position: fixed;
        top: 0;
        bottom: 0;
        left: 0;
        z-index: 50;
        padding: 20px 14px;
        box-shadow: 4px 0 20px rgba(0,0,0,0.03);
      }

      .main {
        margin-left: 250px;
        width: calc(100% - 250px);
      }

      .mobile-menu {
        display: none !important;
      }

      .mobile-backdrop {
        display: none !important;
      }

      .sidebar-close-btn {
        display: none !important;
      }

      .nav-item {
        padding: 9px 10px;
        font-size: 13px;
        gap: 9px;
      }

      .content {
        padding-right: 20px;
        padding-left: 20px;
      }

      .topbar {
        padding-right: 20px;
        padding-left: 20px;
      }

      .stats-grid {
        gap: 10px;
      }

      .stat-card {
        padding: 15px;
      }
    }

    @media (max-width: 820px) {
      .sidebar-resizer {
        display: none !important;
      }

      .main {
        margin-left: 0 !important;
        width: 100% !important;
      }

      .mobile-menu {
        display: inline-flex !important;
      }

      .sidebar {
        width: 280px !important;
        max-width: 85vw !important;
        position: fixed !important;
        top: 0 !important;
        bottom: 0 !important;
        left: 0 !important;
        z-index: 1000 !important;
        transform: translateX(-100%) !important;
        transition: transform 0.28s cubic-bezier(0.16, 1, 0.3, 1) !important;
        box-shadow: 15px 0 35px rgba(0, 0, 0, .15) !important;
        background: var(--white) !important;
        overflow-y: auto !important;
        overflow-x: hidden !important;
      }

      .sidebar.open {
        transform: translateX(0) !important;
      }

      .mobile-backdrop {
        position: fixed !important;
        inset: 0 !important;
        z-index: 999 !important;
        background: rgba(15, 23, 42, 0.5) !important;
        backdrop-filter: blur(2px) !important;
        -webkit-backdrop-filter: blur(2px) !important;
        display: none !important;
      }

      .mobile-backdrop.open {
        display: block !important;
      }

      .sidebar-close-btn {
        display: inline-flex !important;
      }

      .topbar {
        min-height: 68px;
        padding: 11px 16px;
      }

      .top-search {
        width: min(350px, 45vw);
      }

      .stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
      }
    }

    @media (max-width: 560px) {
      .topbar {
        flex-wrap: wrap;
        gap: 10px;
        padding: 10px 14px;
      }

      .topbar-left {
        width: 100%;
      }

      .topbar-right {
        width: 100%;
        gap: 10px;
      }

      .top-search {
        width: 100%;
        flex: 1;
      }

      .profile-divider {
        display: none;
      }

      .admin-profile {
        margin-left: auto;
      }

      .profile-copy {
        display: none;
      }

      .content {
        padding: 25px 14px 35px;
      }

      .page-heading {
        align-items: flex-start;
      }

      .page-description {
        max-width: 250px;
        line-height: 1.55;
      }

      .page-heading>.primary-button {
        min-height: 38px;
        padding: 0 10px;
        font-size: 10px;
      }

      .stats-grid {
        gap: 9px;
      }

      .stat-card {
        padding: 13px;
      }

      .stat-value {
        font-size: 20px;
      }

      .stat-label {
        font-size: 10px;
      }

      .panel-heading {
        align-items: flex-start;
        padding: 17px 14px 13px;
      }

      .panel-filters {
        width: 130px;
      }

      .filter-select {
        width: 100%;
        min-width: 0;
      }

      th,
      td {
        padding-right: 12px;
        padding-left: 12px;
      }

      .table-footer {
        align-items: flex-start;
        flex-direction: column;
        padding: 12px 14px;
      }

      .pagination {
        align-self: flex-end;
      }
    }

    @media (prefers-reduced-motion: reduce) {

      *,
      *::before,
      *::after {
        scroll-behavior: auto !important;
        animation-duration: .01ms !important;
        transition-duration: .01ms !important;
      }
    }

    html {
      scroll-behavior: smooth;
    }

    body {
      background: radial-gradient(ellipse at 92% 3%, rgba(249, 115, 22, .055), transparent 30rem), var(--canvas);
    }

    button,
    a,
    input,
    select {
      -webkit-tap-highlight-color: transparent;
    }

    button:focus-visible,
    a:focus-visible,
    input:focus-visible,
    select:focus-visible {
      outline: 3px solid rgba(249, 115, 22, .28);
      outline-offset: 3px;
    }

    @media (min-width: 1024px) {
      .sidebar {
        width: 264px;
        padding: 29px 19px 22px;
        border-right-color: var(--line);
        box-shadow: 8px 0 32px rgba(65, 43, 26, .025);
      }
    }

    .brand {
      padding-bottom: 36px;
    }

    .brand-mark {
      border-radius: 14px;
      box-shadow: 0 8px 18px rgba(249, 115, 22, .25);
      transition: transform .25s ease, box-shadow .25s ease;
    }

    .brand:hover .brand-mark {
      transform: rotate(-6deg) scale(1.05);
      box-shadow: 0 10px 22px rgba(249, 115, 22, .3);
    }

    .nav-label {
      margin-bottom: 13px;
    }

    .nav-list {
      gap: 7px;
    }

    .nav-item {
      position: relative;
      overflow: hidden;
      min-height: 45px;
      padding: 10px 13px;
      border: 1px solid transparent;
      border-radius: 12px;
      cursor: pointer;
      transition:
        background .22s cubic-bezier(.22, 1, .36, 1),
        border-color .22s cubic-bezier(.22, 1, .36, 1),
        color .2s ease,
        transform .22s cubic-bezier(.22, 1, .36, 1),
        box-shadow .24s cubic-bezier(.22, 1, .36, 1);
    }

    .nav-item::before {
      position: absolute;
      top: 9px;
      bottom: 9px;
      left: 0;
      width: 3.5px;
      border-radius: 0 6px 6px 0;
      background: linear-gradient(180deg, #fb923c 0%, #ea580c 100%);
      opacity: 0;
      transform: scaleY(.35);
      transition: opacity .22s ease, transform .24s cubic-bezier(.22, 1, .36, 1), box-shadow .22s ease;
      content: "";
      z-index: 2;
    }

    .nav-item::after {
      position: absolute;
      inset: 0;
      background: linear-gradient(105deg, transparent 28%, rgba(255, 255, 255, .62) 50%, transparent 72%);
      transform: translateX(-120%);
      transition: transform .55s cubic-bezier(.22, 1, .36, 1);
      pointer-events: none;
      content: "";
      z-index: 1;
    }

    .nav-item:hover {
      transform: translateX(4px);
      background: linear-gradient(100deg, #fff5eb 0%, #fffaf5 100%);
      border-color: rgba(249, 115, 22, .24);
      color: var(--orange-dark);
      box-shadow:
        inset 0 1px 0 rgba(255, 255, 255, .85),
        0 6px 16px rgba(234, 88, 12, .1);
    }

    .nav-item:hover::before {
      opacity: .75;
      transform: scaleY(.72);
    }

    .nav-item:hover::after {
      transform: translateX(120%);
    }

    .nav-item:focus-visible {
      outline: none;
      border-color: rgba(249, 115, 22, .5);
      box-shadow: 0 0 0 3px rgba(249, 115, 22, .2);
    }

    .nav-item:active {
      transform: translateX(2px) scale(.985);
      box-shadow: 0 2px 8px rgba(234, 88, 12, .08);
    }

    .nav-item.active {
      background: linear-gradient(100deg, #ffedd5 0%, #fff7ed 100%);
      border-color: rgba(234, 88, 12, .28);
      color: var(--orange-dark);
      font-weight: 750;
      box-shadow:
        inset 0 1px 0 rgba(255, 255, 255, .85),
        0 8px 20px rgba(234, 88, 12, .13);
    }

    .nav-item.active:hover {
      transform: translateX(3px);
      box-shadow:
        inset 0 1px 0 rgba(255, 255, 255, .9),
        0 10px 22px rgba(234, 88, 12, .16);
    }

    .nav-item.active::before {
      opacity: 1;
      transform: scaleY(1);
      box-shadow: 0 0 10px rgba(249, 115, 22, .45);
    }

    .nav-item svg {
      position: relative;
      z-index: 2;
      transition: transform .24s cubic-bezier(.34, 1.56, .64, 1), color .2s ease, filter .2s ease;
    }

    .nav-item > span {
      position: relative;
      z-index: 2;
    }

    .nav-item:hover svg {
      color: var(--orange);
      transform: scale(1.14) rotate(-4deg);
      filter: drop-shadow(0 2px 5px rgba(249, 115, 22, .28));
    }

    .nav-item.active svg {
      color: var(--orange-dark);
      transform: scale(1.1);
      filter: drop-shadow(0 2px 6px rgba(234, 88, 12, .25));
    }

    .nav-item .nav-badge {
      transition: transform .22s cubic-bezier(.34, 1.56, .64, 1), filter .2s ease, box-shadow .22s ease;
    }

    .nav-item:hover .nav-badge {
      transform: translateX(-2px) scale(1.08);
      filter: brightness(1.06);
      box-shadow: 0 4px 10px rgba(15, 23, 42, .16);
    }

    .sidebar-link {
      position: relative;
      overflow: hidden;
      border-radius: 12px;
      padding: 10px 13px;
      border: 1px solid transparent;
      transition:
        background .22s cubic-bezier(.22, 1, .36, 1),
        border-color .22s ease,
        color .2s ease,
        transform .22s cubic-bezier(.22, 1, .36, 1),
        box-shadow .22s ease;
    }

    .sidebar-link svg {
      width: 18px;
      height: 18px;
      flex: 0 0 auto;
      transition: transform .22s cubic-bezier(.34, 1.56, .64, 1), color .2s ease;
    }

    .sidebar-link:hover {
      background: linear-gradient(100deg, #fff5eb 0%, #fffaf5 100%);
      border-color: rgba(249, 115, 22, .24);
      color: var(--orange-dark);
      transform: translateX(4px);
      box-shadow: 0 6px 14px rgba(234, 88, 12, .08);
    }

    .sidebar-link:hover svg {
      color: var(--orange);
      transform: translateX(-2px) scale(1.1);
    }

    @media (prefers-reduced-motion: reduce) {
      .nav-item::after {
        display: none;
      }
      .nav-item, .nav-item svg, .nav-item .nav-badge, .sidebar-link {
        transition: background .15s ease, color .15s ease, border-color .15s ease;
      }
    }

    @media (min-width: 1024px) {
      .main {
        margin-left: 264px;
      }
    }

    .topbar {
      min-height: 78px;
      padding: 13px 40px;
      border-bottom-color: var(--line);
      background: rgba(255, 255, 255, .86);
      box-shadow: 0 5px 22px rgba(60, 42, 28, .025);
    }

    .crumb strong {
      color: var(--ink);
    }

    .top-search {
      height: 43px;
      border-color: #eaeaea;
      border-radius: 11px;
      background: #fff;
      transition: border-color .2s ease, box-shadow .2s ease, background .2s ease;
    }

    .top-search:focus-within {
      background: #fff;
    }

    .search-button,
    .primary-button {
      border-radius: 10px;
      box-shadow: 0 5px 12px rgba(249, 115, 22, .13);
    }

    .search-button:hover,
    .primary-button:hover {
      transform: translateY(-1px);
      box-shadow: 0 8px 18px rgba(249, 115, 22, .23);
    }

    .admin-profile {
      padding: 5px 10px 5px 5px;
      border-radius: 30px;
      transition: background .2s ease;
    }

    .admin-profile:hover {
      background: #fff7f0;
    }

    .avatar {
      box-shadow: inset 0 0 0 1px rgba(198, 90, 10, .08);
    }

    .logout-button {
      min-height: 35px;
      padding: 0 12px;
      border-color: #eaeaea;
      border-radius: 9px;
      transition: border-color .2s ease, color .2s ease, background .2s ease;
    }

    .logout-button:hover {
      background: #fff8f2;
    }

    .content {
      padding: 36px 40px 54px;
    }

    .page-heading {
      position: relative;
      min-height: 162px;
      align-items: center;
      margin-bottom: 23px;
      padding: 27px 30px;
      overflow: hidden;
      border: 1px solid #f5e8dc;
      border-radius: 20px;
      background:
        radial-gradient(circle at 90% 15%, rgba(249, 115, 22, .11), transparent 13rem),
        linear-gradient(110deg, #fff 0%, #fffaf5 100%);
      box-shadow: 0 10px 30px rgba(95, 62, 35, .035);
      animation: dashboard-enter .5s ease both;
    }

    .page-heading>* {
      position: relative;
      z-index: 1;
    }

    .page-heading::after {
      position: absolute;
      top: -56px;
      right: 13%;
      width: 180px;
      height: 180px;
      border: 1px solid rgba(249, 115, 22, .08);
      border-radius: 50%;
      box-shadow: 0 0 0 23px rgba(249, 115, 22, .025), 0 0 0 48px rgba(249, 115, 22, .018);
      content: "";
      pointer-events: none;
    }

    .eyebrow {
      letter-spacing: 1.45px;
    }

    h1 {
      font-size: clamp(25px, 2.7vw, 33px);
      letter-spacing: -1.2px;
    }

    .page-description {
      color: #777;
      font-size: 13px;
      line-height: 1.65;
    }

    .date-label {
      color: #aaa;
    }

    .page-heading>.primary-button {
      min-height: 44px;
      padding: 0 17px;
    }

    .stats-grid {
      gap: 16px;
      margin-bottom: 25px;
    }

    .stat-card {
      position: relative;
      min-height: 145px;
      padding: 19px 20px;
      overflow: hidden;
      border-color: #f0f0f0;
      border-radius: 16px;
      box-shadow: 0 8px 24px rgba(67, 45, 29, .035);
      animation: dashboard-enter .5s ease both;
      transition: transform .25s ease, border-color .25s ease, box-shadow .25s ease;
    }

    .stat-card::after {
      position: absolute;
      right: -25px;
      bottom: -34px;
      width: 92px;
      height: 92px;
      border-radius: 50%;
      background: rgba(249, 115, 22, .035);
      content: "";
      transition: transform .3s ease, background .3s ease;
    }

    .stat-card:nth-child(1) {
      animation-delay: .06s;
    }

    .stat-card:nth-child(2) {
      animation-delay: .12s;
    }

    .stat-card:nth-child(3) {
      animation-delay: .18s;
    }

    .stat-card:nth-child(4) {
      animation-delay: .24s;
    }

    .stat-card {
      animation-name: dashboard-fade;
    }

    .stat-card:hover {
      transform: translateY(-4px);
      border-color: #f4d8c2;
      box-shadow: 0 15px 32px rgba(67, 45, 29, .08);
    }

    .stat-card:hover::after {
      transform: scale(1.2);
      background: rgba(249, 115, 22, .06);
    }

    .stat-label {
      font-size: 12px;
    }

    .stat-icon {
      width: 39px;
      height: 39px;
      border-radius: 12px;
      transition: transform .25s ease, background .25s ease;
    }

    .stat-card:hover .stat-icon {
      transform: rotate(-5deg) scale(1.06);
      background: var(--orange-pale);
    }

    .stat-value {
      position: relative;
      z-index: 1;
      margin-top: 15px;
      font-size: 26px;
    }

    .stat-note {
      position: relative;
      z-index: 1;
      font-size: 10px;
    }

    .table-panel {
      border-color: #eee;
      border-radius: 17px;
      box-shadow: 0 12px 34px rgba(67, 45, 29, .045);
      animation: dashboard-enter .55s .12s ease both;
    }

    .panel-heading {
      padding: 22px 23px 17px;
    }

    .panel-title {
      font-size: 16px;
    }

    .panel-subtitle {
      font-size: 11px;
    }

    .filter-select {
      height: 39px;
      border-color: #eaeaea;
      border-radius: 10px;
      transition: border-color .2s ease, box-shadow .2s ease;
    }

    .filter-select:focus {
      box-shadow: 0 0 0 3px rgba(249, 115, 22, .08);
    }

    thead {
      background: #fafafa;
    }

    th {
      padding-top: 13px;
      padding-bottom: 13px;
      color: #999;
    }

    td {
      padding-top: 15px;
      padding-bottom: 15px;
      border-top-color: #f2f2f2;
    }

    tbody tr {
      transition: background .18s ease, box-shadow .18s ease;
    }

    tbody tr:hover {
      background: #fffaf6;
    }

    tbody tr:hover td:first-child {
      box-shadow: inset 3px 0 var(--orange);
    }

    .status-badge {
      padding: 6px 10px;
    }

    .action-button {
      min-height: 30px;
      padding: 0 9px;
      border-radius: 8px;
      transition: transform .18s ease, background .18s ease;
    }

    .action-button:hover {
      transform: translateY(-1px);
    }

    .table-footer {
      padding: 15px 21px;
      border-top-color: #f1f1f1;
    }

    .page-button {
      transition: color .18s ease, border-color .18s ease, background .18s ease, transform .18s ease;
    }

    .page-button:hover:not(:disabled) {
      transform: translateY(-1px);
      background: #fff8f2;
      border-color: #f5e5d7;
    }

    .page-button.current {
      box-shadow: 0 4px 10px rgba(249, 115, 22, .2);
    }

    dialog {
      border-radius: 19px;
    }

    dialog[open] {
      animation: modal-enter .22s ease both;
    }

    @keyframes rdModalPop {
      from { opacity: 0; transform: translateY(10px) scale(0.985); }
      to { opacity: 1; transform: translateY(0) scale(1); }
    }

    #record-dialog {
      width: min(740px, calc(100vw - 32px));
      max-height: min(90vh, 840px);
      border-radius: 22px;
      border: 1px solid rgba(251, 146, 60, 0.35);
      box-shadow: 0 28px 80px rgba(15, 23, 42, 0.28), 0 0 0 1px rgba(255, 255, 255, 0.65) inset;
      overflow: hidden;
      animation: rdModalPop 0.2s cubic-bezier(0.22, 1, 0.36, 1);
    }

    #record-dialog[open] {
      display: flex;
      flex-direction: column;
    }

    #record-dialog .modal-head {
      padding: 18px 24px 16px;
      background: linear-gradient(135deg, #fff7ed 0%, #fffaf5 55%, #ffffff 100%);
      border-bottom: 1px solid #ffedd5;
      flex-shrink: 0;
    }

    .rd-head-title-wrap {
      display: flex;
      align-items: center;
      gap: 13px;
      min-width: 0;
    }

    .rd-head-icon {
      width: 40px;
      height: 40px;
      border-radius: 12px;
      background: linear-gradient(135deg, #f97316 0%, #ea580c 100%);
      color: #ffffff;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      box-shadow: 0 6px 16px rgba(234, 88, 12, 0.28);
      flex-shrink: 0;
    }

    #record-dialog .modal-head h2 {
      font-size: 18px;
      font-weight: 800;
      color: #0f172a;
      line-height: 1.25;
    }

    #record-dialog .modal-head p {
      font-size: 12.5px;
      color: #64748b;
      margin-top: 3px;
    }

    #record-dialog .modal-form {
      padding: 0;
      display: flex;
      flex-direction: column;
      flex: 1;
      min-height: 0;
    }

    #record-dialog .form-fields {
      padding: 20px 24px;
      overflow-y: auto;
      overflow-x: hidden;
      flex: 1;
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 14px 16px;
      align-content: start;
      background: #ffffff;
    }

    #record-dialog .form-fields::-webkit-scrollbar {
      width: 7px;
    }

    #record-dialog .form-fields::-webkit-scrollbar-track {
      background: #fffaf5;
    }

    #record-dialog .form-fields::-webkit-scrollbar-thumb {
      background: #fed7aa;
      border-radius: 999px;
    }

    #record-dialog .form-fields::-webkit-scrollbar-thumb:hover {
      background: #fb923c;
    }

    #record-dialog .field.field-span-full,
    #record-dialog .options-master-box {
      grid-column: 1 / -1;
    }

    #record-dialog .field label {
      display: block;
      font-size: 12px;
      font-weight: 700;
      color: #334155;
      margin-bottom: 6px;
    }

    #record-dialog .field input,
    #record-dialog .field select,
    #record-dialog .field textarea {
      width: 100%;
      border: 1.5px solid #e2e8f0;
      border-radius: 11px;
      background: #ffffff;
      font-size: 13px;
      color: #0f172a;
      transition: border-color .18s ease, background-color .18s ease, box-shadow .18s ease;
    }

    #record-dialog .field input:not([type="file"]),
    #record-dialog .field select {
      height: 42px;
      padding: 0 13px;
    }

    #record-dialog .field input::placeholder,
    #record-dialog .field textarea::placeholder {
      color: #94a3b8;
    }

    #record-dialog input:-webkit-autofill,
    #record-dialog input:-webkit-autofill:hover,
    #record-dialog input:-webkit-autofill:focus {
      -webkit-box-shadow: 0 0 0 1000px #ffffff inset !important;
      -webkit-text-fill-color: #0f172a !important;
      caret-color: #0f172a;
      transition: background-color 9999s ease-out 0s;
    }

    #record-dialog .field input:hover,
    #record-dialog .field select:hover,
    #record-dialog .field textarea:hover {
      border-color: #fdba74;
      background: #fffdfb;
    }

    #record-dialog .field input:focus,
    #record-dialog .field select:focus,
    #record-dialog .field textarea:focus {
      outline: none;
      border-color: #f97316;
      background: #ffffff;
      box-shadow: 0 0 0 3.5px rgba(249, 115, 22, 0.16);
    }

    #record-dialog .field input.rd-autofill-flash {
      border-color: #fb923c;
      background: #fff7ed;
    }

    /* === CUSTOM DROPDOWN CHO RECORD DIALOG (DANH MỤC, NHÀ HÀNG, TRẠNG THÁI, VAI TRÒ) === */
    .rd-custom-select {
      position: relative;
      width: 100%;
    }

    .rd-select-native-input {
      position: absolute !important;
      left: 14px !important;
      bottom: 2px !important;
      width: 1px !important;
      height: 1px !important;
      padding: 0 !important;
      border: 0 !important;
      opacity: 0 !important;
      pointer-events: none !important;
    }

    .rd-select-trigger {
      width: 100%;
      min-height: 42px;
      padding: 7px 36px 7px 12px;
      border: 1.5px solid #e2e8f0;
      border-radius: 11px;
      background: #ffffff;
      color: #0f172a;
      font-size: 13px;
      font-weight: 600;
      text-align: left;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
      position: relative;
      cursor: pointer;
      transition: border-color .18s ease, background-color .18s ease, box-shadow .18s ease;
    }

    .rd-select-trigger:hover {
      border-color: #fdba74;
      background: #fffdfb;
    }

    .rd-custom-select.is-open .rd-select-trigger,
    .rd-select-trigger:focus-visible {
      outline: none;
      border-color: #f97316;
      background: #ffffff;
      box-shadow: 0 0 0 3.5px rgba(249, 115, 22, 0.16);
    }

    .rd-select-trigger-content {
      display: flex;
      align-items: center;
      gap: 8px;
      min-width: 0;
      flex: 1;
    }

    .rd-select-lead-icon {
      width: 22px;
      height: 22px;
      border-radius: 7px;
      background: #fff7ed;
      border: 1px solid #ffedd5;
      color: #ea580c;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
    }

    .rd-select-value {
      display: block;
      min-width: 0;
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
      line-height: 1.35;
    }

    .rd-select-trigger.is-placeholder .rd-select-value {
      color: #94a3b8;
      font-weight: 500;
    }

    .rd-select-chevron {
      position: absolute;
      right: 11px;
      top: 50%;
      transform: translateY(-50%);
      color: #64748b;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      pointer-events: none;
      transition: transform .2s cubic-bezier(0.22, 1, 0.36, 1), color .18s ease;
    }

    .rd-custom-select.is-open .rd-select-chevron {
      transform: translateY(-50%) rotate(180deg);
      color: #ea580c;
    }

    @keyframes rdFloatingDropIn {
      from {
        opacity: 0;
        transform: translateY(-4px) scale(0.985);
      }
      to {
        opacity: 1;
        transform: translateY(0) scale(1);
      }
    }

    .rd-floating-dropdown {
      position: absolute;
      z-index: 220;
      background: #ffffff;
      border: 1.5px solid #fed7aa;
      border-radius: 14px;
      box-shadow: 0 20px 46px rgba(15, 23, 42, 0.18), 0 4px 14px rgba(234, 88, 12, 0.1);
      overflow: hidden;
      animation: rdFloatingDropIn .15s cubic-bezier(0.16, 1, 0.3, 1);
    }

    .rd-floating-dropdown[hidden] {
      display: none !important;
    }

    .rd-select-search-wrap {
      position: relative;
      padding: 9px 10px 8px;
      background: linear-gradient(180deg, #fffaf5 0%, #ffffff 100%);
      border-bottom: 1px solid #f1f5f9;
    }

    .rd-select-search-icon {
      position: absolute;
      left: 20px;
      top: 50%;
      transform: translateY(-50%);
      color: #94a3b8;
      display: inline-flex;
      pointer-events: none;
    }

    .rd-select-search-input {
      width: 100%;
      height: 35px;
      padding: 0 11px 0 32px;
      border: 1.5px solid #fed7aa;
      border-radius: 9px;
      background: #ffffff;
      font-size: 12.5px;
      color: #0f172a;
      outline: none;
      transition: border-color .16s ease, box-shadow .16s ease;
    }

    .rd-select-search-input::placeholder {
      color: #94a3b8;
    }

    .rd-select-search-input:focus {
      border-color: #f97316;
      box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.13);
    }

    .rd-select-list {
      max-height: 230px;
      overflow-y: auto;
      padding: 6px;
      display: grid;
      gap: 2px;
    }

    .rd-select-list::-webkit-scrollbar {
      width: 6px;
    }

    .rd-select-list::-webkit-scrollbar-track {
      background: #fffaf5;
    }

    .rd-select-list::-webkit-scrollbar-thumb {
      background: #fed7aa;
      border-radius: 999px;
    }

    .rd-select-list::-webkit-scrollbar-thumb:hover {
      background: #fb923c;
    }

    .rd-select-option {
      width: 100%;
      padding: 8px 11px;
      border: 1px solid transparent;
      border-radius: 9px;
      background: transparent;
      text-align: left;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      cursor: pointer;
      transition: background-color .14s ease, border-color .14s ease, color .14s ease;
    }

    .rd-select-option:hover,
    .rd-select-option.is-active {
      background: #fff7ed;
      border-color: #ffedd5;
    }

    .rd-select-option.is-selected {
      background: linear-gradient(135deg, #fff7ed 0%, #ffedd5 100%);
      border-color: #fdba74;
    }

    .rd-select-option-main {
      min-width: 0;
      flex: 1;
      display: flex;
      flex-direction: column;
      gap: 2px;
    }

    .rd-select-option-label {
      font-size: 13px;
      font-weight: 600;
      color: #1e293b;
      line-height: 1.38;
      white-space: normal;
      word-break: break-word;
    }

    .rd-select-option:hover .rd-select-option-label,
    .rd-select-option.is-active .rd-select-option-label {
      color: #c2410c;
    }

    .rd-select-option.is-selected .rd-select-option-label {
      color: #c2410c;
      font-weight: 700;
    }

    .rd-select-option-sub {
      font-size: 11px;
      color: #64748b;
      line-height: 1.32;
      white-space: normal;
      word-break: break-word;
    }

    .rd-select-check {
      width: 18px;
      height: 18px;
      border-radius: 999px;
      background: #ea580c;
      color: #ffffff;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
      opacity: 0;
      transform: scale(0.75);
      transition: opacity .14s ease, transform .14s ease;
    }

    .rd-select-option.is-selected .rd-select-check {
      opacity: 1;
      transform: scale(1);
    }

    .rd-select-empty {
      padding: 14px 12px;
      text-align: center;
      font-size: 12px;
      color: #94a3b8;
      font-weight: 600;
    }

    #record-dialog .modal-actions {
      padding: 14px 24px;
      background: linear-gradient(180deg, #f8fafc 0%, #f1f5f9 100%);
      border-top: 1px solid #e2e8f0;
      margin-top: 0;
      flex-shrink: 0;
      gap: 10px;
    }

    .modal-actions .secondary-button,
    .modal-actions .primary-button {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 6px;
      height: 41px;
      min-height: 41px;
      padding: 0 22px;
      border-radius: 11px;
      font-size: 13.5px;
      font-weight: 700;
      line-height: 1;
      cursor: pointer;
      user-select: none;
      white-space: nowrap;
      transition: background .16s ease, border-color .16s ease, color .16s ease, box-shadow .16s ease, transform .12s ease;
    }

    #record-dialog .modal-actions .secondary-button,
    #record-dialog .modal-actions .primary-button {
      height: 41px;
      padding: 0 22px;
      border-radius: 11px;
      font-size: 13.5px;
      font-weight: 700;
      cursor: pointer;
      user-select: none;
      transition: background .16s ease, border-color .16s ease, color .16s ease, box-shadow .16s ease, transform .12s ease;
    }

    #review-reply-dialog {
      width: min(540px, calc(100vw - 32px));
      border: 1px solid rgba(251, 146, 60, .35);
      overflow: hidden;
    }

    #review-reply-dialog .modal-head {
      background: linear-gradient(135deg, #fff7ed 0%, #fffaf5 55%, #fff 100%);
      border-bottom-color: #ffedd5;
    }

    #review-reply-form {
      padding: 20px 22px;
    }

    #review-reply-description {
      margin: 0 0 14px;
      color: #64748b;
      font-size: 13px;
    }

    #review-reply-form label {
      display: block;
      margin-bottom: 7px;
      color: #334155;
      font-size: 12px;
      font-weight: 700;
    }

    #review-reply-text {
      width: 100%;
      min-height: 132px;
      padding: 11px 12px;
      border: 1.5px solid #e2e8f0;
      border-radius: 11px;
      outline: 0;
      background: #fff;
      color: #0f172a;
      font: inherit;
      font-size: 13px;
      resize: vertical;
      transition: border-color .18s ease, box-shadow .18s ease;
    }

    #review-reply-text:focus {
      border-color: #f97316;
      box-shadow: 0 0 0 3px rgba(249, 115, 22, .16);
    }

    #review-reply-form .modal-actions {
      margin-top: 16px;
    }

    #detail-dialog {
      width: min(720px, 94vw);
      max-width: 720px;
      max-height: 90vh;
      margin: auto;
      padding: 0;
      border: 1px solid #e2e8f0;
      border-radius: 20px;
      background: #ffffff;
      box-shadow: 0 28px 64px -15px rgba(15, 23, 42, 0.34);
      overflow: hidden;
    }

    #detail-dialog[open] {
      display: flex;
      flex-direction: column;
    }

    #detail-dialog::backdrop {
      background: rgba(15, 23, 42, 0.56);
      backdrop-filter: blur(4px);
    }

    #detail-dialog .modal-head {
      flex-shrink: 0;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 16px;
      padding: 18px 24px;
      background: linear-gradient(180deg, #fffaf5 0%, #ffffff 100%);
      border-bottom: 1px solid #f1f5f9;
    }

    #detail-dialog-body {
      flex: 1 1 auto;
      min-height: 0;
      overflow-y: auto;
      scrollbar-width: thin;
      padding: 20px 24px;
      background: #ffffff;
    }

    #detail-dialog .modal-actions {
      flex-shrink: 0;
      margin-top: 0;
      padding: 14px 24px;
      background: #f8fafc;
      border-top: 1px solid #e2e8f0;
      display: flex;
      align-items: center;
      justify-content: flex-end;
      gap: 10px;
    }

    .dd-hero-card {
      display: grid;
      grid-template-columns: 132px minmax(0, 1fr);
      gap: 18px;
      align-items: start;
      padding: 16px;
      background: linear-gradient(135deg, #ffffff 0%, #fffbf7 100%);
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04);
      margin-bottom: 18px;
    }

    .dd-hero-thumb {
      width: 132px;
      height: 132px;
      border-radius: 14px;
      object-fit: cover;
      border: 1px solid #e2e8f0;
      box-shadow: 0 6px 16px rgba(15, 23, 42, 0.08);
      background: #fff;
      display: block;
    }

    .dd-hero-badges {
      display: flex;
      align-items: center;
      gap: 6px;
      flex-wrap: wrap;
      margin-bottom: 6px;
    }

    .dd-hero-title {
      font-size: 1.12rem;
      font-weight: 800;
      color: #0f172a;
      line-height: 1.3;
      margin: 0 0 8px;
    }

    .dd-price-row {
      display: flex;
      align-items: baseline;
      gap: 10px;
      flex-wrap: wrap;
      margin-bottom: 12px;
    }

    .dd-price-final {
      font-size: 1.32rem;
      font-weight: 850;
      color: #ea580c;
      letter-spacing: -0.02em;
    }

    .dd-price-old {
      font-size: 0.9rem;
      color: #94a3b8;
      text-decoration: line-through;
    }

    .dd-discount-tag {
      background: #fee2e2;
      color: #dc2626;
      font-size: 11px;
      font-weight: 800;
      padding: 2px 8px;
      border-radius: 999px;
    }

    .dd-meta-grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 8px;
    }

    .dd-meta-item {
      padding: 7px 10px;
      border-radius: 10px;
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      font-size: 0.79rem;
      color: #334155;
      line-height: 1.35;
    }

    .dd-meta-item.is-full {
      grid-column: 1 / -1;
    }

    .dd-meta-item span {
      display: block;
      font-size: 0.7rem;
      font-weight: 700;
      color: #64748b;
      text-transform: uppercase;
      letter-spacing: 0.03em;
      margin-bottom: 2px;
    }

    .dd-web-link {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      margin-top: 12px;
      padding: 6px 12px;
      border-radius: 999px;
      background: #fff7ed;
      border: 1px solid #fed7aa;
      font-size: 0.8rem;
      font-weight: 750;
      color: #ea580c;
      text-decoration: none;
      transition: background .15s ease, border-color .15s ease, transform .15s ease;
    }

    .dd-web-link:hover {
      background: #ffedd5;
      border-color: #fb923c;
      transform: translateY(-1px);
    }

    .dd-section {
      margin-bottom: 16px;
    }

    .dd-section:last-child {
      margin-bottom: 0;
    }

    .dd-section-label {
      font-size: 0.82rem;
      font-weight: 800;
      color: #334155;
      margin-bottom: 8px;
      display: flex;
      align-items: center;
      justify-content: space-between;
    }

    .dd-gallery-row {
      display: flex;
      gap: 10px;
      flex-wrap: wrap;
    }

    .dd-gallery-thumb {
      width: 60px;
      height: 60px;
      border-radius: 10px;
      object-fit: cover;
      border: 2px solid #e2e8f0;
      cursor: pointer;
      transition: border-color .15s ease, transform .15s ease, box-shadow .15s ease;
    }

    .dd-gallery-thumb:hover,
    .dd-gallery-thumb.is-active {
      border-color: #f97316;
      transform: translateY(-1px);
      box-shadow: 0 4px 10px rgba(249, 115, 22, 0.18);
    }

    .dd-desc-box {
      padding: 12px 14px;
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-left: 3px solid #f97316;
      border-radius: 12px;
      font-size: 0.86rem;
      color: #334155;
      line-height: 1.58;
    }

    .dd-review-list {
      display: flex;
      flex-direction: column;
      gap: 8px;
      max-height: 210px;
      overflow-y: auto;
      scrollbar-width: thin;
    }

    .dd-review-card {
      padding: 10px 12px;
      border: 1px solid #e2e8f0;
      border-radius: 12px;
      background: #ffffff;
      font-size: 0.83rem;
      display: flex;
      gap: 10px;
      align-items: flex-start;
    }

    .dd-review-avatar {
      width: 30px;
      height: 30px;
      border-radius: 50%;
      background: #fff7ed;
      border: 1px solid #fed7aa;
      color: #ea580c;
      font-size: 0.78rem;
      font-weight: 800;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
    }

    @media (max-width: 560px) {
      .dd-hero-card {
        grid-template-columns: 1fr;
      }
      .dd-hero-thumb {
        width: 100%;
        height: 180px;
      }
      .dd-meta-grid {
        grid-template-columns: 1fr;
      }
    }

    #record-dialog .modal-actions .primary-button {
      background: linear-gradient(135deg, #f97316 0%, #ea580c 100%);
      border: 1px solid #ea580c;
      color: #ffffff;
      box-shadow: 0 4px 12px rgba(234, 88, 12, 0.24);
    }

    #record-dialog .modal-actions .primary-button:hover:not(:disabled) {
      background: linear-gradient(135deg, #ea580c 0%, #c2410c 100%);
      border-color: #c2410c;
      transform: translateY(-1.5px);
      box-shadow: 0 8px 20px rgba(194, 65, 12, 0.34);
    }

    #record-dialog .modal-actions .primary-button:active:not(:disabled) {
      background: linear-gradient(135deg, #9a3412 0%, #7c2d12 100%);
      border-color: #7c2d12;
      transform: translateY(1px) scale(0.97);
      box-shadow: 0 2px 6px rgba(124, 45, 18, 0.35);
    }

    .modal-close,
    .secondary-button {
      cursor: pointer;
      transition: background .16s ease, border-color .16s ease, color .16s ease, box-shadow .16s ease, transform .14s ease;
    }

    .modal-close {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 34px;
      height: 34px;
      padding: 0;
      border: 1.5px solid #e2e8f0;
      border-radius: 10px;
      background: #ffffff;
      color: #64748b;
      font-size: 0;
      line-height: 1;
      flex-shrink: 0;
    }

    .modal-close svg {
      display: block;
      width: 16px;
      height: 16px;
      pointer-events: none;
    }

    .modal-close:hover {
      background: #fee2e2;
      border-color: #fca5a5;
      color: #dc2626;
      transform: rotate(90deg);
    }

    .modal-close:active {
      background: #fecaca;
      border-color: #f87171;
      color: #b91c1c;
      transform: rotate(90deg) scale(0.9);
    }

    .secondary-button {
      background: #ffffff;
      border: 1.5px solid #e2e8f0;
      color: #334155;
    }

    .secondary-button:hover {
      border-color: #fb923c;
      background: #fff7ed;
      color: #c2410c;
      transform: translateY(-1px);
      box-shadow: 0 4px 12px rgba(249, 115, 22, 0.14);
    }

    .secondary-button:active {
      border-color: #ea580c;
      background: #ffedd5;
      color: #9a3412;
      transform: translateY(1px) scale(0.97);
      box-shadow: none;
    }

    .rd-media-card {
      display: grid;
      grid-template-columns: minmax(0, 1fr) 210px;
      gap: 16px;
      align-items: stretch;
      padding: 14px;
      border-radius: 14px;
      border: 1.5px solid #fed7aa;
      background: linear-gradient(135deg, #fffaf5 0%, #ffffff 100%);
      transition: border-color .18s ease, box-shadow .18s ease;
    }

    .rd-media-card:hover {
      border-color: #fb923c;
      box-shadow: 0 8px 22px rgba(249, 115, 22, 0.08);
    }

    .rd-media-inputs {
      min-width: 0;
      display: flex;
      flex-direction: column;
      justify-content: center;
    }

    .rd-media-preview-wrap {
      border-radius: 12px;
      border: 1px solid #e2e8f0;
      background: #f8fafc;
      overflow: hidden;
      display: flex;
      align-items: center;
      justify-content: center;
      min-height: 142px;
      max-height: 175px;
      box-shadow: 0 4px 14px rgba(15, 23, 42, 0.06);
    }

    .image-upload {
      margin-top: 10px;
    }

    .image-upload input[type="file"] {
      height: auto;
      padding: 8px 10px;
      background: #fffaf5;
      border: 1.5px dashed #fdba74;
      border-radius: 10px;
      font-size: 12px;
      color: #475569;
      cursor: pointer;
      transition: background .16s ease, border-color .16s ease;
    }

    .image-upload input[type="file"]:hover {
      background: #fff7ed;
      border-color: #f97316;
    }

    .image-upload input[type="file"]:active {
      background: #ffedd5;
      border-color: #ea580c;
    }

    .image-upload input[type="file"]::file-selector-button {
      margin-right: 10px;
      padding: 6px 13px;
      border: 1px solid #fdba74;
      border-radius: 8px;
      background: #ffffff;
      color: #ea580c;
      font-weight: 700;
      font-size: 12px;
      cursor: pointer;
      transition: background .16s ease, border-color .16s ease, color .16s ease, transform .12s ease;
    }

    .image-upload input[type="file"]::file-selector-button:hover {
      background: #ea580c;
      border-color: #ea580c;
      color: #ffffff;
    }

    .image-upload input[type="file"]::file-selector-button:active {
      background: #9a3412;
      border-color: #9a3412;
      color: #ffffff;
      transform: scale(0.96);
    }

    .image-upload-hint {
      display: block;
      margin-top: 6px;
      color: #64748b;
      font-size: 11px;
      line-height: 1.45;
    }

    .image-preview {
      display: block;
      width: 100%;
      height: 100%;
      min-height: 142px;
      max-height: 175px;
      margin-top: 0;
      border: 0;
      border-radius: 0;
      object-fit: cover;
      transition: transform .25s ease;
    }

    .rd-media-preview-wrap:hover .image-preview {
      transform: scale(1.03);
    }

    .image-preview[hidden] {
      display: none;
    }

    #image-preview:not([hidden]) + span {
      display: none;
    }

    @media (max-width: 620px) {
      #record-dialog .form-fields {
        grid-template-columns: 1fr;
        padding: 16px;
      }

      .rd-media-card {
        grid-template-columns: 1fr;
      }
    }

    .image-preview[hidden] {
      display: none;
    }

    #image-preview:not([hidden]) + span {
      display: none;
    }

    .image-preview-error {
      color: #b94a48;
    }

    .product-image-cell {
      display: flex;
      align-items: center;
      gap: 8px;
      min-width: 180px;
    }

    .product-image-cell img {
      width: 40px;
      height: 40px;
      flex: 0 0 auto;
      border-radius: 7px;
      background: #fff7ed;
      object-fit: cover;
    }

    .product-image-cell span {
      overflow: hidden;
      max-width: 170px;
      color: #777;
      text-overflow: ellipsis;
      white-space: nowrap;
    }

    .toast {
      border-radius: 12px;
    }

    #chat-inbox[hidden] {
      display: none !important;
    }

    .chat-inbox {
      display: grid;
      grid-template-columns: minmax(320px, 360px) minmax(0, 1fr);
      gap: 18px;
      min-height: 620px;
      height: calc(100vh - 180px);
      max-height: 880px;
    }

    .chat-inbox-panel {
      min-width: 0;
      overflow: hidden;
      border: 1px solid #e2e8f0;
      border-radius: 20px;
      background: #fff;
      box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.04), 0 4px 6px -2px rgba(0, 0, 0, 0.02);
      display: flex;
      flex-direction: column;
    }

    /* Left Sidebar: Conversations & Mode Switcher */
    .chat-inbox-heading {
      padding: 16px 18px;
      border-bottom: 1px solid #f1f5f9;
      background: #ffffff;
      display: flex;
      flex-direction: column;
      gap: 12px;
      flex-shrink: 0;
    }

    .chat-heading-top-row {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
    }

    .chat-heading-brand {
      display: flex;
      align-items: center;
      gap: 10px;
    }

    .chat-badge-icon {
      width: 36px;
      height: 36px;
      border-radius: 10px;
      background: linear-gradient(135deg, #fff7ed 0%, #ffedd5 100%);
      border: 1px solid #fed7aa;
      display: grid;
      place-items: center;
      font-size: 18px;
    }

    .chat-heading-brand h2 {
      margin: 0;
      font-size: 15px;
      font-weight: 800;
      color: #0f172a;
      letter-spacing: -0.2px;
    }

    .chat-heading-brand p {
      margin: 2px 0 0;
      color: #64748b;
      font-size: 11px;
    }

    .chat-refresh-icon-btn {
      width: 32px;
      height: 32px;
      border-radius: 8px;
      border: 1px solid #e2e8f0;
      background: #f8fafc;
      color: #64748b;
      cursor: pointer;
      display: grid;
      place-items: center;
      transition: all .2s ease;
    }

    .chat-refresh-icon-btn:hover {
      background: #f1f5f9;
      color: #0f172a;
      border-color: #cbd5e1;
    }

    .chat-refresh-icon-btn.spinning svg {
      animation: spin 0.6s linear infinite;
    }

    @keyframes spin {
      from { transform: rotate(0deg); }
      to { transform: rotate(360deg); }
    }

    /* Modern Mode Switcher Card */
    .chat-mode-control-card {
      background: linear-gradient(135deg, #fffaf5 0%, #fff1e6 100%);
      border: 1px solid #fed7aa;
      border-radius: 14px;
      padding: 12px;
      display: flex;
      flex-direction: column;
      gap: 8px;
    }

    .chat-mode-card-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
    }

    .chat-mode-label {
      font-size: 11px;
      font-weight: 750;
      color: #9a3412;
    }

    .chat-mode-status-tag {
      font-size: 10.5px;
      font-weight: 800;
      padding: 2px 8px;
      border-radius: 20px;
    }

    .chat-mode-status-tag.mode-auto {
      background: #f97316;
      color: #ffffff;
      box-shadow: 0 2px 6px rgba(249, 115, 22, 0.25);
    }

    .chat-mode-status-tag.mode-admin {
      background: #059669;
      color: #ffffff;
      box-shadow: 0 2px 6px rgba(5, 150, 105, 0.25);
    }

    .chat-mode-switch-group {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 6px;
      background: rgba(255, 255, 255, 0.6);
      padding: 4px;
      border-radius: 10px;
      border: 1px solid rgba(254, 215, 170, 0.8);
    }

    .btn-mode-pill {
      border: 0;
      background: transparent;
      padding: 7px 10px;
      border-radius: 8px;
      font-size: 11.5px;
      font-weight: 750;
      color: #64748b;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 5px;
      transition: all .2s ease;
    }

    .btn-mode-pill:hover:not(.active) {
      background: rgba(255, 255, 255, 0.9);
      color: #0f172a;
    }

    .btn-mode-pill.active {
      background: #ea580c;
      color: #ffffff;
      box-shadow: 0 3px 8px rgba(234, 88, 12, 0.3);
    }

    .btn-mode-pill[data-mode="admin"].active {
      background: #059669;
      box-shadow: 0 3px 8px rgba(5, 150, 105, 0.3);
    }

    .chat-mode-hint {
      margin: 0;
      font-size: 10.5px;
      line-height: 1.45;
      color: #9a3412;
    }

    /* Search Box */
    .chat-search-box {
      display: flex;
      align-items: center;
      gap: 8px;
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 10px;
      padding: 0 10px;
      height: 36px;
      transition: all .15s ease;
    }

    .chat-search-box:focus-within {
      border-color: #f97316;
      background: #ffffff;
      box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.1);
    }

    .chat-search-box svg {
      color: #94a3b8;
      flex-shrink: 0;
    }

    .chat-search-box input {
      border: 0;
      background: transparent;
      outline: 0;
      width: 100%;
      font-size: 12px;
      color: #0f172a;
    }

    .chat-search-box input::placeholder {
      color: #94a3b8;
    }

    /* Conversations List */
    .chat-conversation-list {
      flex: 1;
      min-height: 0;
      overflow-y: auto;
      padding: 6px;
      display: flex;
      flex-direction: column;
      gap: 4px;
    }

    .chat-conversation-item {
      display: flex;
      align-items: flex-start;
      gap: 12px;
      width: 100%;
      padding: 12px 14px;
      border: 1px solid transparent;
      border-radius: 12px;
      background: #ffffff;
      text-align: left;
      cursor: pointer;
      transition: all .15s ease;
    }

    .chat-conversation-item:hover {
      background: #f8fafc;
      border-color: #f1f5f9;
    }

    .chat-conversation-item.active {
      background: #fff7ed;
      border-color: #fed7aa;
      border-left: 4px solid #f97316;
      box-shadow: 0 2px 8px rgba(249, 115, 22, 0.08);
    }

    .conv-avatar {
      width: 38px;
      height: 38px;
      border-radius: 50%;
      background: linear-gradient(135deg, #e0f2fe 0%, #bae6fd 100%);
      color: #0369a1;
      font-weight: 800;
      font-size: 15px;
      display: grid;
      place-items: center;
      flex-shrink: 0;
    }

    .chat-conversation-item.active .conv-avatar {
      background: linear-gradient(135deg, #f97316 0%, #ea580c 100%);
      color: #ffffff;
    }

    .conv-info {
      flex: 1;
      min-width: 0;
      display: flex;
      flex-direction: column;
      gap: 3px;
    }

    .conv-top-row {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
    }

    .conv-name {
      font-size: 13px;
      font-weight: 750;
      color: #0f172a;
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
    }

    .conv-time {
      font-size: 11px;
      color: #94a3b8;
      white-space: nowrap;
      flex-shrink: 0;
    }

    .conv-bottom-row {
      display: flex;
      align-items: center;
    }

    .conv-preview {
      margin: 0;
      font-size: 12px;
      color: #64748b;
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
      line-height: 1.4;
    }

    .prefix-user {
      color: #0f172a;
      font-weight: 600;
    }

    .prefix-admin {
      color: #ea580c;
      font-weight: 700;
    }

    .prefix-ai {
      color: #8b5cf6;
      font-weight: 700;
    }

    .conv-meta-row {
      display: flex;
      align-items: center;
      margin-top: 2px;
    }

    .conv-tag {
      font-size: 10px;
      font-weight: 600;
      padding: 1px 6px;
      border-radius: 4px;
      background: #f1f5f9;
      color: #64748b;
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
    }

    .chat-empty-state {
      padding: 30px 16px;
      text-align: center;
      color: #94a3b8;
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 8px;
    }

    .chat-empty-state .empty-icon {
      font-size: 28px;
    }

    .chat-empty-state p {
      margin: 0;
      font-size: 12px;
      line-height: 1.5;
    }

    /* Right Main Chat Thread */
    .chat-thread {
      display: flex;
      flex-direction: column;
      min-height: 0;
    }

    .chat-thread-heading {
      padding: 12px 18px;
      border-bottom: 1px solid #f1f5f9;
      background: #ffffff;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      flex-wrap: wrap;
      flex-shrink: 0;
      position: relative;
    }

    .chat-customer-profile {
      display: flex;
      align-items: center;
      gap: 12px;
      min-width: 0;
      flex: 1 1 auto;
    }

    .chat-customer-avatar {
      width: 44px;
      height: 44px;
      border-radius: 50%;
      background: linear-gradient(135deg, #fed7aa 0%, #f97316 100%);
      color: #ffffff;
      font-size: 18px;
      font-weight: 800;
      display: grid;
      place-items: center;
      flex-shrink: 0;
      box-shadow: 0 2px 8px rgba(249, 115, 22, 0.2);
    }

    .chat-customer-info {
      display: flex;
      flex-direction: column;
      gap: 3px;
      min-width: 0;
    }

    .chat-customer-name-row {
      display: flex;
      align-items: center;
      gap: 8px;
      flex-wrap: wrap;
    }

    .chat-customer-name-row h2 {
      margin: 0;
      font-size: 15px;
      font-weight: 800;
      color: #0f172a;
      letter-spacing: -0.2px;
      white-space: normal;
      word-break: break-word;
    }

    .chat-customer-type-badge {
      font-size: 10px;
      font-weight: 700;
      padding: 2px 8px;
      border-radius: 999px;
      background: #f1f5f9;
      color: #475569;
      white-space: nowrap;
      display: inline-flex;
      align-items: center;
    }

    .chat-customer-info p {
      margin: 0;
      font-size: 11.5px;
      color: #64748b;
      word-break: break-all;
      line-height: 1.4;
    }

    .chat-date-separator {
      display: flex;
      align-items: center;
      justify-content: center;
      margin: 18px 0 10px;
      position: relative;
    }

    .chat-date-separator::before {
      content: '';
      position: absolute;
      left: 10%;
      right: 10%;
      top: 50%;
      height: 1px;
      background: #e2e8f0;
      z-index: 1;
    }

    .chat-date-separator span {
      position: relative;
      z-index: 2;
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      color: #64748b;
      font-size: 10.5px;
      font-weight: 750;
      padding: 3px 12px;
      border-radius: 20px;
      letter-spacing: 0.3px;
    }

    .chat-thread-actions {
      display: flex;
      align-items: center;
      gap: 8px;
      flex-wrap: wrap;
      flex-shrink: 0;
    }

    .chat-assistant-status-pill {
      font-size: 11px;
      font-weight: 700;
      padding: 5px 12px;
      border-radius: 20px;
      display: inline-flex;
      align-items: center;
      gap: 5px;
      white-space: nowrap;
    }

    .chat-assistant-status-pill.auto {
      background: #eff6ff;
      color: #1d4ed8;
      border: 1px solid #bfdbfe;
    }

    .chat-assistant-status-pill.direct {
      background: #ecfdf5;
      color: #047857;
      border: 1px solid #a7f3d0;
    }

    .chat-assistant-status-pill.paused {
      background: #fffbeb;
      color: #b45309;
      border: 1px solid #fde68a;
    }

    @media (max-width: 900px) {
      .chat-thread-heading {
        flex-direction: column;
        align-items: stretch;
        gap: 10px;
      }
      .chat-customer-profile {
        width: 100%;
      }
      .chat-thread-actions {
        width: 100%;
        justify-content: flex-start;
        padding-top: 8px;
        border-top: 1px dashed #f1f5f9;
      }
    }

    /* Message List */
    .admin-chat-messages {
      flex: 1;
      min-height: 0;
      overflow-y: auto;
      padding: 20px;
      background: #f8fafc;
      display: flex;
      flex-direction: column;
      gap: 12px;
    }

    .chat-thread-empty {
      margin: auto;
      text-align: center;
      color: #94a3b8;
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 8px;
    }

    .chat-thread-empty span {
      font-size: 32px;
    }

    .chat-thread-empty p {
      margin: 0;
      font-size: 13px;
    }

    .admin-chat-message {
      width: fit-content;
      max-width: min(80%, 600px);
      padding: 12px 16px;
      border-radius: 16px 16px 16px 4px;
      background: #ffffff;
      border: 1px solid #e2e8f0;
      box-shadow: 0 2px 6px rgba(0, 0, 0, 0.04);
      display: flex;
      flex-direction: column;
      gap: 6px;
      margin-bottom: 14px;
      transition: transform 0.15s ease, box-shadow 0.15s ease;
    }

    /* Outgoing Admin Message */
    .admin-chat-message.outgoing {
      align-self: flex-end;
      border-radius: 16px 16px 4px 16px;
      background: linear-gradient(135deg, #fffaf5 0%, #fff7ed 100%);
      border-color: #fed7aa;
      box-shadow: 0 2px 10px rgba(249, 115, 22, 0.08);
    }

    /* AI Assistant Message */
    .admin-chat-message.assistant {
      align-self: flex-start;
      border-radius: 16px 16px 16px 4px;
      background: linear-gradient(135deg, #faf5ff 0%, #f5f3ff 100%);
      border-color: #ddd6fe;
      box-shadow: 0 2px 10px rgba(139, 92, 246, 0.08);
    }

    /* Consecutive messages from same sender: compact spacing (4px) */
    .admin-chat-message.outgoing + .admin-chat-message.outgoing,
    .admin-chat-message:not(.outgoing):not(.assistant) + .admin-chat-message:not(.outgoing):not(.assistant),
    .admin-chat-message.assistant + .admin-chat-message.assistant,
    .admin-chat-message.same-sender-consecutive {
      margin-top: -10px;
    }

    .admin-msg-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      margin-bottom: 4px;
    }

    /* Distinct Sender Badges */
    .admin-msg-sender-badge {
      display: inline-flex;
      align-items: center;
      gap: 5px;
      font-size: 11px;
      font-weight: 750;
      padding: 3px 9px;
      border-radius: 999px;
      line-height: 1.25;
      letter-spacing: 0.01em;
      white-space: nowrap;
    }

    .admin-msg-sender-badge.badge-customer {
      background: #eff6ff;
      border: 1px solid #bfdbfe;
      color: #1e40af;
    }

    .admin-msg-sender-badge.badge-admin {
      background: #fef3c7;
      border: 1px solid #fde68a;
      color: #92400e;
    }

    .admin-msg-sender-badge.badge-ai {
      background: #f3e8ff;
      border: 1px solid #d8b4fe;
      color: #6b21a8;
    }

    .admin-msg-time {
      font-size: 11px;
      font-weight: 500;
      color: #94a3b8;
      white-space: nowrap;
    }

    .admin-msg-text {
      font-size: 13.5px;
      line-height: 1.6;
      color: #1e293b;
      word-break: break-word;
    }

    .admin-chat-message.outgoing .admin-msg-text {
      color: #431407;
    }

    .admin-chat-message.assistant .admin-msg-text {
      color: #3b0764;
    }

    /* AI Copilot Bar */
    .admin-chat-ai-bar {
      padding: 10px 16px;
      background: linear-gradient(135deg, #fff7ed 0%, #fffaf5 100%);
      border-top: 1px solid #fed7aa;
      border-bottom: 1px solid #ffedd5;
      flex-shrink: 0;
    }

    .ai-bar-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      margin-bottom: 8px;
    }

    .ai-bar-title {
      display: flex;
      align-items: center;
      gap: 6px;
      font-size: 11.5px;
      font-weight: 750;
      color: #9a3412;
    }

    .ai-sparkle {
      font-size: 14px;
    }

    .ai-action-btn {
      padding: 6px 12px;
      font-size: 11.5px;
      font-weight: 750;
      border-radius: 8px;
      border: 1px solid #f97316;
      background: linear-gradient(135deg, #f97316 0%, #ea580c 100%);
      color: #ffffff;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      gap: 5px;
      box-shadow: 0 2px 6px rgba(234, 88, 12, 0.2);
      transition: all .18s ease;
    }

    .ai-action-btn:hover {
      transform: translateY(-1px);
      box-shadow: 0 4px 10px rgba(234, 88, 12, 0.3);
    }

    .ai-action-btn.secondary {
      background: #ffffff;
      color: #c2410c;
      border-color: #fdba74;
      box-shadow: none;
    }

    .ai-action-btn.secondary:hover {
      background: #fff7ed;
      border-color: #ea580c;
    }

    .ai-action-btn.btn-sm {
      padding: 4px 10px;
      font-size: 11px;
    }

    .ai-quick-chips {
      display: flex;
      align-items: center;
      gap: 6px;
      overflow-x: auto;
      padding-bottom: 2px;
    }

    .quick-chip-label {
      font-size: 11px;
      font-weight: 700;
      color: #9a3412;
      white-space: nowrap;
    }

    .ai-chip {
      padding: 4px 10px;
      font-size: 11px;
      font-weight: 600;
      border-radius: 20px;
      border: 1px solid #fed7aa;
      background: #ffffff;
      color: #7c2d12;
      cursor: pointer;
      white-space: nowrap;
      transition: all .15s ease;
    }

    .ai-chip:hover {
      background: #f97316;
      color: #ffffff;
      border-color: #f97316;
      transform: translateY(-1px);
    }

    /* Chat Input Form */
    .admin-chat-form {
      padding: 12px 18px;
      background: #ffffff;
      border-top: 1px solid #f1f5f9;
      flex-shrink: 0;
      display: flex;
      align-items: center;
      gap: 10px;
    }

    /* Tools Cluster: Product Picker + Attachment Button */
    .admin-chat-tools-cluster {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      flex-shrink: 0;
    }

    .btn-attach-trigger {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 38px;
      height: 38px;
      border-radius: 12px;
      border: 1px solid #fed7aa;
      background: #fff7ed;
      color: #ea580c;
      cursor: pointer;
      transition: all 0.2s ease;
      flex-shrink: 0;
    }

    .btn-attach-trigger:hover {
      background: #f97316;
      color: #ffffff;
      border-color: #f97316;
      box-shadow: 0 4px 12px rgba(249, 115, 22, 0.25);
      transform: translateY(-1px);
    }

    /* Upload Preview Strip */
    .admin-chat-upload-preview {
      display: flex;
      align-items: center;
      gap: 12px;
      padding: 10px 18px;
      background: linear-gradient(135deg, #fffaf5 0%, #fff7ed 100%);
      border-top: 1px solid #fed7aa;
      border-bottom: 1px solid #ffedd5;
      flex-shrink: 0;
      animation: fadeInPreview 0.2s ease;
    }

    @keyframes fadeInPreview {
      from { opacity: 0; transform: translateY(4px); }
      to { opacity: 1; transform: translateY(0); }
    }

    .admin-preview-thumb-wrap {
      position: relative;
      width: 44px;
      height: 44px;
      border-radius: 8px;
      border: 1px solid #fed7aa;
      background: #ffffff;
      flex-shrink: 0;
    }

    #admin-preview-thumb {
      width: 100%;
      height: 100%;
      object-fit: cover;
      border-radius: 7px;
      display: block;
    }

    .admin-btn-remove-preview {
      position: absolute;
      top: -7px;
      right: -7px;
      width: 20px;
      height: 20px;
      border-radius: 50%;
      background: #ef4444;
      color: #ffffff;
      border: 2px solid #ffffff;
      font-size: 13px;
      font-weight: bold;
      line-height: 1;
      display: flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      box-shadow: 0 2px 5px rgba(0, 0, 0, 0.2);
      transition: all 0.15s ease;
      padding: 0;
    }

    .admin-btn-remove-preview:hover {
      background: #dc2626;
      transform: scale(1.1);
    }

    .admin-preview-meta {
      display: flex;
      flex-direction: column;
      gap: 2px;
      min-width: 0;
      overflow: hidden;
    }

    .admin-preview-filename {
      font-size: 12px;
      font-weight: 600;
      color: #1e293b;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
      max-width: 260px;
    }

    .admin-preview-filesize {
      font-size: 11px;
      color: #64748b;
    }

    .admin-chat-input-wrapper {
      display: flex;
      align-items: center;
      gap: 10px;
      background: #f8fafc;
      border: 1px solid #cbd5e1;
      border-radius: 12px;
      padding: 4px 6px 4px 14px;
      transition: all .18s ease;
      flex: 1;
      min-width: 0;
    }

    .admin-chat-input-wrapper:focus-within {
      border-color: #f97316;
      background: #ffffff;
      box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.12);
    }

    .admin-chat-input-wrapper input {
      flex: 1;
      min-width: 0;
      height: 38px;
      border: 0;
      background: transparent;
      outline: 0;
      font-size: 13.5px;
      color: #0f172a;
    }

    .admin-chat-input-wrapper input::placeholder {
      color: #94a3b8;
    }

    .admin-chat-input-wrapper button {
      height: 36px;
      padding: 0 16px;
      border: 0;
      border-radius: 9px;
      background: linear-gradient(135deg, #f97316 0%, #ea580c 100%);
      color: #ffffff;
      font-size: 13px;
      font-weight: 750;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      box-shadow: 0 2px 6px rgba(249, 115, 22, 0.25);
      transition: all .18s ease;
    }

    .admin-chat-input-wrapper button:hover:not(:disabled) {
      transform: translateY(-1px);
      box-shadow: 0 4px 10px rgba(249, 115, 22, 0.35);
    }

    .admin-chat-input-wrapper button:disabled {
      cursor: wait;
      opacity: 0.6;
    }

    #admin-chat-feedback {
      min-height: 18px;
      margin: 0;
      padding: 0 18px 8px;
      color: #059669;
      font-size: 11px;
      font-weight: 600;
    }

    #admin-chat-feedback.error {
      color: #dc2626;
    }

    .ai-chip {
      padding: 3px 8px;
      font-size: 10px;
      border-radius: 12px;
      border: 1px solid #fed7aa;
      background: #fff;
      color: #7c2d12;
      cursor: pointer;
      white-space: nowrap;
      transition: all .15s ease;
    }

    .ai-chip:hover {
      background: #f97316;
      color: #fff;
      border-color: #f97316;
    }

    /* Kho Món Ăn FASTFOOD (Product Picker Drawer) */
    .chat-inbox-panel.chat-thread {
      position: relative;
      overflow: hidden;
    }

    .btn-picker-trigger {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 6px 12px;
      border-radius: 12px;
      border: 1px solid #fed7aa;
      background: #fff7ed;
      color: #ea580c;
      font-size: 12.5px;
      font-weight: 700;
      cursor: pointer;
      transition: all 0.2s ease;
      flex-shrink: 0;
    }

    .btn-picker-trigger:hover {
      background: #f97316;
      color: #fff;
      border-color: #f97316;
      box-shadow: 0 4px 12px rgba(249, 115, 22, 0.25);
    }

    .admin-product-picker-drawer {
      position: absolute;
      top: 0;
      right: 0;
      bottom: 0;
      width: 440px;
      max-width: 100%;
      background: #ffffff;
      border-left: 1px solid #e2e8f0;
      box-shadow: -10px 0 30px rgba(0, 0, 0, 0.1);
      display: flex;
      flex-direction: column;
      z-index: 100;
      transition: transform 0.3s cubic-bezier(0.16, 1, 0.3, 1);
      animation: drawerSlideIn 0.28s ease-out;
    }

    .admin-product-picker-drawer[hidden] {
      display: none !important;
    }

    @keyframes drawerSlideIn {
      from { transform: translateX(100%); }
      to { transform: translateX(0); }
    }

    .picker-drawer-header {
      padding: 14px 18px;
      border-bottom: 1px solid #f1f5f9;
      display: flex;
      align-items: center;
      justify-content: space-between;
      background: #f8fafc;
      flex-shrink: 0;
    }

    .picker-header-title {
      display: flex;
      align-items: center;
      gap: 10px;
    }

    .picker-header-icon {
      font-size: 24px;
    }

    .picker-header-title h3 {
      margin: 0;
      font-size: 15px;
      font-weight: 800;
      color: #0f172a;
    }

    .picker-header-title p {
      margin: 2px 0 0;
      font-size: 11.5px;
      color: #64748b;
    }

    .picker-header-actions {
      display: flex;
      align-items: center;
      gap: 6px;
    }

    .picker-icon-btn {
      width: 32px;
      height: 32px;
      border-radius: 8px;
      border: 1px solid #e2e8f0;
      background: #fff;
      color: #64748b;
      display: grid;
      place-items: center;
      cursor: pointer;
      transition: all 0.15s ease;
    }

    .picker-icon-btn:hover {
      background: #f1f5f9;
      color: #0f172a;
    }

    .picker-close-btn {
      font-size: 16px;
      font-weight: 700;
    }

    .picker-close-btn:hover {
      background: #fee2e2;
      color: #dc2626;
      border-color: #fecaca;
    }

    .picker-drawer-controls {
      padding: 12px 16px;
      border-bottom: 1px solid #f1f5f9;
      display: flex;
      flex-direction: column;
      gap: 10px;
      background: #fff;
      flex-shrink: 0;
    }

    .picker-search-box {
      position: relative;
      display: flex;
      align-items: center;
    }

    .picker-search-box svg {
      position: absolute;
      left: 12px;
      color: #94a3b8;
    }

    .picker-search-box input {
      width: 100%;
      padding: 8px 32px 8px 34px;
      border-radius: 10px;
      border: 1px solid #e2e8f0;
      font-size: 13px;
      outline: none;
      transition: border-color 0.15s ease;
    }

    .picker-search-box input:focus {
      border-color: #f97316;
      box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.15);
    }

    .picker-clear-btn {
      position: absolute;
      right: 8px;
      border: none;
      background: transparent;
      color: #94a3b8;
      font-size: 12px;
      cursor: pointer;
    }

    .picker-status-tabs {
      display: flex;
      gap: 6px;
      overflow-x: auto;
      scrollbar-width: none;
    }

    .picker-status-tabs::-webkit-scrollbar {
      display: none;
    }

    .picker-tab {
      padding: 6px 10px;
      border-radius: 8px;
      border: 1px solid #e2e8f0;
      background: #f8fafc;
      color: #475569;
      font-size: 11.5px;
      font-weight: 650;
      white-space: nowrap;
      cursor: pointer;
      transition: all 0.15s ease;
    }

    .picker-tab:hover {
      background: #f1f5f9;
    }

    .picker-tab.active {
      background: #f97316;
      color: #fff;
      border-color: #f97316;
    }

    .picker-category-filter {
      display: flex;
      align-items: center;
      gap: 8px;
      font-size: 12px;
      color: #64748b;
    }

    .picker-select {
      flex: 1;
      padding: 5px 10px;
      border-radius: 8px;
      border: 1px solid #e2e8f0;
      font-size: 12px;
      outline: none;
    }

    .picker-product-list {
      flex: 1;
      overflow-y: auto;
      padding: 12px 16px;
      display: flex;
      flex-direction: column;
      gap: 10px;
    }

    /* Product Card Item in Picker */
    .picker-product-card {
      display: flex;
      gap: 12px;
      padding: 10px;
      border-radius: 12px;
      border: 1px solid #e2e8f0;
      background: #fff;
      transition: all 0.15s ease;
    }

    .picker-product-card:hover {
      border-color: #fed7aa;
      background: #fffdfa;
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
    }

    .picker-card-thumb-wrap {
      position: relative;
      width: 72px;
      height: 72px;
      border-radius: 10px;
      overflow: hidden;
      background: #f8fafc;
      flex-shrink: 0;
      border: 1px solid #f1f5f9;
    }

    .picker-card-thumb {
      width: 100%;
      height: 100%;
      object-fit: cover;
    }

    .picker-card-body {
      flex: 1;
      min-width: 0;
      display: flex;
      flex-direction: column;
      gap: 3px;
    }

    .picker-card-title-row {
      display: flex;
      align-items: baseline;
      justify-content: space-between;
      gap: 8px;
    }

    .picker-card-name {
      margin: 0;
      font-size: 13px;
      font-weight: 750;
      color: #0f172a;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .picker-card-category {
      font-size: 10.5px;
      color: #94a3b8;
      flex-shrink: 0;
    }

    .picker-card-price-row {
      display: flex;
      align-items: baseline;
      gap: 6px;
    }

    .picker-price-current {
      font-size: 13.5px;
      font-weight: 800;
      color: #ea580c;
    }

    .picker-price-old {
      font-size: 11px;
      color: #94a3b8;
      text-decoration: line-through;
    }

    .picker-card-desc {
      margin: 0;
      font-size: 11px;
      color: #64748b;
      line-height: 1.35;
      display: -webkit-box;
      -webkit-line-clamp: 1;
      -webkit-box-orient: vertical;
      overflow: hidden;
    }

    .picker-card-footer {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
      margin-top: 4px;
    }

    .picker-status-tag {
      font-size: 10px;
      font-weight: 700;
      padding: 2px 6px;
      border-radius: 6px;
    }

    .picker-status-tag.in_stock {
      background: #dcfce7;
      color: #166534;
    }

    .picker-status-tag.out_of_stock {
      background: #ffedd5;
      color: #9a3412;
    }

    .picker-status-tag.unavailable_today {
      background: #fee2e2;
      color: #991b1b;
    }

    .btn-picker-send-chat {
      display: inline-flex;
      align-items: center;
      gap: 5px;
      padding: 5px 10px;
      border-radius: 8px;
      border: none;
      background: linear-gradient(135deg, #f97316 0%, #ea580c 100%);
      color: #fff;
      font-size: 11px;
      font-weight: 700;
      cursor: pointer;
      transition: all 0.15s ease;
    }

    .btn-picker-send-chat:hover {
      transform: translateY(-1px);
      box-shadow: 0 4px 10px rgba(249, 115, 22, 0.35);
    }

    .picker-drawer-footer {
      padding: 10px 16px;
      border-top: 1px solid #f1f5f9;
      background: #f8fafc;
      display: flex;
      align-items: center;
      justify-content: space-between;
      font-size: 11px;
      color: #64748b;
      flex-shrink: 0;
    }

    .picker-guide-text {
      color: #f97316;
    }

    /* Message product card bubble in Admin Chat */
    .admin-msg-product-card {
      display: flex;
      gap: 10px;
      padding: 10px;
      border-radius: 12px;
      border: 1px solid #fed7aa;
      background: #ffffff;
      margin-top: 6px;
      max-width: 320px;
    }

    .admin-product-card-thumb {
      width: 60px;
      height: 60px;
      aspect-ratio: 1 / 1;
      border-radius: 8px;
      object-fit: cover;
      flex-shrink: 0;
    }

    .admin-product-card-info {
      flex: 1;
      min-width: 0;
      display: flex;
      flex-direction: column;
      gap: 2px;
    }

    .admin-product-card-tag {
      font-size: 9.5px;
      font-weight: 800;
      color: #ea580c;
      text-transform: uppercase;
    }

    .admin-product-card-title {
      margin: 0;
      font-size: 12.5px;
      font-weight: 750;
      color: #0f172a;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .admin-product-card-price-row {
      display: flex;
      align-items: baseline;
      gap: 6px;
    }

    .admin-product-card-price {
      font-size: 13px;
      font-weight: 800;
      color: #ea580c;
    }

    .admin-product-card-old-price {
      font-size: 10.5px;
      color: #94a3b8;
      text-decoration: line-through;
    }

    .admin-product-card-preview-note {
      font-size: 10px;
      color: #16a34a;
      font-weight: 600;
    }

    /* Message Image Bubble in Admin Chat */
    .admin-msg-image-bubble {
      max-width: 320px;
      width: 100%;
      border-radius: 12px;
      overflow: hidden;
      margin-top: 6px;
      cursor: zoom-in;
      border: 1px solid #e2e8f0;
      background: #f8fafc;
      box-shadow: 0 2px 8px rgba(0,0,0,0.06);
      transition: transform 0.2s ease, box-shadow 0.2s ease;
    }

    .admin-msg-image-bubble:hover {
      transform: scale(1.02);
      box-shadow: 0 4px 14px rgba(0,0,0,0.12);
    }

    .admin-chat-image-thumb {
      display: block;
      width: 100%;
      max-height: 280px;
      height: auto;
      object-fit: contain;
      background: #f1f5f9;
    }

    /* Admin Lightbox Modal */
    .admin-chat-lightbox-modal {
      position: fixed;
      inset: 0;
      z-index: 999999;
      display: flex;
      align-items: center;
      justify-content: center;
      animation: ffFadeIn 0.2s ease;
    }

    .admin-chat-lightbox-modal[hidden] {
      display: none !important;
    }

    .admin-lightbox-backdrop {
      position: absolute;
      inset: 0;
      background: rgba(15, 23, 42, 0.85);
      backdrop-filter: blur(4px);
    }

    .admin-lightbox-container {
      position: relative;
      z-index: 1;
      max-width: 90vw;
      max-height: 85vh;
    }

    .admin-lightbox-img,
    .admin-lightbox-container img {
      max-width: 100%;
      max-height: 85vh;
      object-fit: contain;
      border-radius: 12px;
      box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
    }

    .admin-lightbox-close {
      position: absolute;
      top: -16px;
      right: -16px;
      width: 36px;
      height: 36px;
      border-radius: 50%;
      background: #ffffff;
      color: #0f172a;
      border: none;
      font-size: 18px;
      font-weight: 700;
      display: flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.25);
      transition: all 0.15s ease;
    }

    .admin-lightbox-close:hover {
      background: #f97316;
      color: #ffffff;
      transform: scale(1.1);
    }

    .nav-badge-ai {
      background: linear-gradient(135deg, #8b5cf6, #ec4899);
      color: #fff;
      font-weight: 800;
    }

    .reviews-controls {
      display: flex;
      align-items: center;
      gap: 10px;
    }

    .reviews-filter-select {
      min-width: 140px;
      height: 36px;
    }

    .ai-send-icon {
      width: 16px;
      height: 16px;
    }

    /* --- Dedicated Admin AI Chatbot Panel --- */
    .ai-bot-panel {
      border: 1px solid #eee;
      border-radius: 17px;
      background: #fff;
      box-shadow: var(--shadow);
      overflow: hidden;
      display: flex;
      flex-direction: column;
      height: calc(100vh - 210px);
      min-height: 520px;
    }

    .ai-bot-panel[hidden] {
      display: none !important;
    }

    .ai-bot-container {
      display: flex;
      flex-direction: column;
      height: 100%;
    }

    .ai-bot-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 16px 20px;
      background: linear-gradient(135deg, #1e1b4b 0%, #312e81 100%);
      color: #fff;
    }

    .ai-bot-header-left {
      display: flex;
      align-items: center;
      gap: 12px;
    }

    .ai-avatar-wrap {
      position: relative;
      width: 42px;
      height: 42px;
      border-radius: 12px;
      background: linear-gradient(135deg, #8b5cf6 0%, #ec4899 100%);
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 20px;
      box-shadow: 0 4px 12px rgba(139, 92, 246, 0.4);
    }

    .ai-status-indicator.online {
      position: absolute;
      bottom: -2px;
      right: -2px;
      width: 12px;
      height: 12px;
      border-radius: 50%;
      background: #22c55e;
      border: 2px solid #1e1b4b;
    }

    .ai-bot-header h2 {
      margin: 0;
      font-size: 16px;
      font-weight: 800;
      color: #fff;
      letter-spacing: .2px;
    }

    .ai-bot-header p {
      margin: 3px 0 0;
      font-size: 11px;
      color: #cbd5e1;
    }

    .ai-clear-btn {
      padding: 6px 12px;
      font-size: 11px;
      font-weight: 700;
      border-radius: 8px;
      border: 1px solid rgba(255, 255, 255, 0.2);
      background: rgba(255, 255, 255, 0.1);
      color: #fff;
      cursor: pointer;
      transition: all .2s ease;
    }

    .ai-clear-btn:hover {
      background: rgba(255, 255, 255, 0.25);
    }

    .ai-bot-chat-window {
      flex: 1;
      overflow-y: auto;
      padding: 20px;
      background: #f8fafc;
      display: flex;
      flex-direction: column;
      gap: 16px;
    }

    .ai-chat-bubble {
      width: fit-content;
      max-width: min(85%, 760px);
      padding: 14px 18px;
      border-radius: 16px;
      background: #fff;
      border: 1px solid #e2e8f0;
      box-shadow: 0 2px 6px rgba(0, 0, 0, 0.04);
      animation: modal-enter .25s ease both;
    }

    .ai-chat-bubble.assistant {
      align-self: flex-start;
      border-left: 4px solid #8b5cf6;
      background: #ffffff;
    }

    .ai-chat-bubble.user {
      align-self: flex-end;
      background: linear-gradient(135deg, #f97316 0%, #ea580c 100%);
      color: #fff;
      border: none;
      box-shadow: 0 4px 12px rgba(249, 115, 22, 0.25);
    }

    .ai-chat-bubble.user p {
      color: #fff !important;
    }

    .ai-chat-bubble.user strong {
      color: #fff !important;
    }

    .ai-chat-bubble.user .bubble-time {
      color: rgba(255, 255, 255, 0.8) !important;
    }

    .bubble-header {
      display: flex;
      align-items: center;
      gap: 8px;
      margin-bottom: 8px;
      font-size: 11px;
      color: #64748b;
    }

    .bubble-avatar {
      font-size: 14px;
    }

    .bubble-header strong {
      color: #1e293b;
      font-weight: 700;
    }

    .bubble-time {
      margin-left: auto;
      font-size: 10px;
      color: #94a3b8;
    }

    .bubble-body {
      font-size: 13px;
      line-height: 1.65;
      color: #334155;
    }

    .bubble-body p {
      margin: 0 0 8px;
    }

    .bubble-body p:last-child {
      margin-bottom: 0;
    }

    .bubble-body ul {
      margin: 6px 0 10px 18px;
      padding: 0;
    }

    .bubble-body li {
      margin-bottom: 4px;
    }

    .bubble-body blockquote {
      margin: 8px 0;
      padding: 8px 12px;
      background: #f1f5f9;
      border-left: 3px solid #f97316;
      border-radius: 0 8px 8px 0;
      font-style: italic;
    }

    .ai-prompt-suggestions {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
      margin-top: 14px;
      padding-top: 12px;
      border-top: 1px dashed #e2e8f0;
    }

    .prompt-chip {
      padding: 6px 12px;
      font-size: 11px;
      font-weight: 600;
      border-radius: 20px;
      border: 1px solid #cbd5e1;
      background: #f8fafc;
      color: #334155;
      cursor: pointer;
      transition: all .15s ease;
    }

    .prompt-chip:hover {
      background: #8b5cf6;
      color: #fff;
      border-color: #8b5cf6;
      transform: translateY(-1px);
    }

    .ai-bot-input-form {
      display: flex;
      gap: 10px;
      padding: 14px 18px;
      background: #fff;
      border-top: 1px solid #e2e8f0;
    }

    .ai-bot-input-form input {
      flex: 1;
      height: 44px;
      padding: 0 16px;
      border: 1px solid #cbd5e1;
      border-radius: 12px;
      outline: none;
      font-size: 13px;
      transition: border-color .15s ease;
    }

    .ai-bot-input-form input:focus {
      border-color: #8b5cf6;
      box-shadow: 0 0 0 3px rgba(139, 92, 246, 0.12);
    }

    .ai-bot-input-form button {
      padding: 0 20px;
      height: 44px;
      border: none;
      border-radius: 12px;
      background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
      color: #fff;
      font-size: 13px;
      font-weight: 700;
      cursor: pointer;
      display: flex;
      align-items: center;
      gap: 6px;
      box-shadow: 0 4px 12px rgba(139, 92, 246, 0.3);
      transition: all .15s ease;
    }

    .ai-bot-input-form button:hover {
      background: linear-gradient(135deg, #7c3aed 0%, #6d28d9 100%);
      transform: translateY(-1px);
    }

    .ai-bot-input-form button:disabled {
      opacity: .6;
      cursor: wait;
    }

    .section-purpose {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 20px;
      margin-bottom: 20px;
      padding: 17px 20px;
      border: 1px solid #f1e7de;
      border-radius: 14px;
      background: linear-gradient(110deg, #fff, #fffaf5);
      animation: dashboard-enter .4s ease both;
    }

    .section-purpose-copy {
      min-width: 0;
    }

    .section-purpose-label {
      display: block;
      margin-bottom: 5px;
      color: var(--orange-dark);
      font-size: 10px;
      font-weight: 800;
      letter-spacing: .8px;
      text-transform: uppercase;
    }

    .section-purpose-text {
      margin: 0;
      color: #777;
      font-size: 12px;
      line-height: 1.65;
    }

    .section-purpose-metric {
      flex: 0 0 auto;
      padding-left: 18px;
      border-left: 1px solid #f0e5db;
      text-align: right;
    }

    .section-purpose-metric strong {
      display: block;
      color: var(--ink);
      font-size: 19px;
      font-weight: 800;
    }

    .section-purpose-metric span {
      display: block;
      margin-top: 3px;
      color: #999;
      font-size: 10px;
    }

    .analytics-grid {
      display: grid;
      grid-template-columns: minmax(0, 1.5fr) minmax(260px, .85fr);
      gap: 16px;
      margin-bottom: 20px;
      animation: dashboard-enter .5s .08s ease both;
    }

    .analytics-grid[hidden] {
      display: none;
    }

    .stats-grid[hidden],
    .section-purpose[hidden] {
      display: none;
    }

    .analytics-card {
      min-width: 0;
      padding: 21px 22px;
      border: 1px solid #eee;
      border-radius: 16px;
      background: #fff;
      box-shadow: 0 10px 28px rgba(67, 45, 29, .04);
    }

    .analytics-heading {
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 12px;
      margin-bottom: 15px;
    }

    .analytics-title {
      margin: 0;
      font-size: 14px;
      font-weight: 800;
    }

    .analytics-caption {
      margin: 5px 0 0;
      color: #999;
      font-size: 10px;
      line-height: 1.5;
    }

    .analytics-heading-main {
      display: flex;
      flex: 1 1 auto;
      min-width: 0;
      align-items: flex-start;
      justify-content: space-between;
      gap: 16px;
    }

    .analytics-heading-controls {
      display: inline-flex;
      align-items: center;
      gap: 10px;
      flex: 0 0 auto;
    }

    .revenue-time-select {
      height: 32px;
      padding: 0 12px;
      border-radius: 999px;
      border: 1px solid #e7ded5;
      background: #fff;
      color: #4b3e36;
      font-size: 11px;
      font-weight: 700;
      cursor: pointer;
      outline: none;
      transition: all .2s ease;
      box-shadow: 0 1px 3px rgba(0, 0, 0, .03);
    }

    .revenue-time-select:hover {
      border-color: #ea580c;
      color: #ea580c;
    }

    .revenue-time-select:focus {
      border-color: #ea580c;
      box-shadow: 0 0 0 3px rgba(234, 88, 12, .15);
    }

    .chart-summary {
      display: flex;
      gap: 9px;
    }

    .chart-summary-item {
      min-width: 90px;
      padding: 8px 11px;
      border: 1px solid #f3eee9;
      border-radius: 11px;
      background: #fffaf6;
    }

    .chart-summary-item span {
      display: block;
      color: #999;
      font-size: 9px;
    }

    .chart-summary-item strong {
      display: block;
      margin-top: 3px;
      color: #35302c;
      font-size: 12px;
    }

    .realtime-badge {
      display: inline-flex;
      flex: 0 0 auto;
      align-items: center;
      gap: 6px;
      padding: 6px 9px;
      border-radius: 20px;
      background: #fff7ed;
      color: #a75a20;
      font-size: 9px;
      font-weight: 750;
    }

    .realtime-badge::before {
      width: 7px;
      height: 7px;
      border-radius: 50%;
      background: #aaa;
      content: "";
    }

    .realtime-badge.connected {
      background: #eaf8f1;
      color: #16835d;
    }

    .realtime-badge.connected::before {
      background: #15966a;
      box-shadow: 0 0 0 3px rgba(21, 150, 106, .12);
    }

    .realtime-badge.disconnected {
      background: #fff1f1;
      color: #b94a48;
    }

    .realtime-badge.disconnected::before {
      background: #dc5656;
    }

    .revenue-chart {
      display: block;
      width: 100%;
      height: auto;
      overflow: visible;
    }

    .revenue-chart[hidden],
    .donut-chart[hidden],
    .donut-legend[hidden] {
      display: none;
    }

    .revenue-chart text {
      fill: #999;
      font-family: inherit;
      font-size: 10px;
    }

    .revenue-chart .chart-grid {
      stroke: #f0f0f0;
      stroke-width: 1;
      stroke-dasharray: 4 5;
    }

    .revenue-chart .chart-axis {
      stroke: #e8e4e0;
      stroke-width: 1;
    }

    .revenue-chart .chart-area {
      fill: url(#sales-area-gradient);
    }

    .revenue-chart .chart-line {
      fill: none;
      stroke: url(#sales-line-gradient);
      stroke-linecap: round;
      stroke-linejoin: round;
      stroke-width: 3.5;
    }

    .revenue-chart .chart-point-halo {
      fill: #fff2e8;
    }

    .revenue-chart .chart-point {
      fill: #fff;
      stroke: #f97316;
      stroke-width: 2.5;
      transition: r .15s ease;
    }

    .revenue-chart .chart-point-group:hover .chart-point {
      r: 6;
    }

    .revenue-chart .chart-guide {
      stroke: #fed7aa;
      stroke-width: 1;
      stroke-dasharray: 3 4;
    }

    .donut-content {
      display: flex;
      align-items: center;
      gap: 19px;
      min-height: 190px;
    }

    .donut-chart {
      position: relative;
      display: grid;
      flex: 0 0 auto;
      width: 148px;
      height: 148px;
      place-items: center;
      border-radius: 50%;
      background: #f2f2f2;
      transition: background .35s ease, transform .25s ease;
    }

    .donut-chart:hover {
      transform: scale(1.025);
    }

    .donut-chart::before {
      position: absolute;
      width: 94px;
      height: 94px;
      border-radius: 50%;
      background: #fff;
      content: "";
    }

    .donut-center {
      position: relative;
      z-index: 1;
      max-width: 80px;
      text-align: center;
    }

    .donut-center strong {
      display: block;
      overflow: hidden;
      color: var(--ink);
      font-size: 15px;
      font-weight: 800;
      text-overflow: ellipsis;
      white-space: nowrap;
    }

    .donut-center span {
      display: block;
      margin-top: 4px;
      color: #999;
      font-size: 9px;
    }

    .donut-legend {
      display: grid;
      flex: 1;
      gap: 10px;
      min-width: 0;
      margin: 0;
      padding: 0;
      list-style: none;
    }

    .donut-legend li {
      display: grid;
      grid-template-columns: 9px minmax(0, 1fr) auto;
      align-items: center;
      gap: 7px;
      min-width: 0;
    }

    .legend-swatch {
      width: 8px;
      height: 8px;
      border-radius: 3px;
    }

    .legend-name {
      overflow: hidden;
      color: #777;
      font-size: 10px;
      text-overflow: ellipsis;
      white-space: nowrap;
    }

    .legend-value {
      color: #555;
      font-size: 9px;
      font-weight: 750;
      white-space: nowrap;
    }

    .chart-empty {
      display: grid;
      min-height: 180px;
      place-items: center;
      color: #999;
      font-size: 11px;
      text-align: center;
    }

    .chart-empty[hidden] {
      display: none;
    }

    #reviews-section[hidden] {
      display: none;
    }

    .reviews-panel {
      overflow: hidden;
      border: 1px solid #eee;
      border-radius: 17px;
      background: #fff;
      box-shadow: var(--shadow);
    }

    .reviews-panel-heading {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 14px;
      padding: 21px 23px;
      border-bottom: 1px solid #f1f1f1;
    }

    .reviews-panel-heading h2 {
      margin: 0;
      font-size: 16px;
    }

    .reviews-panel-heading p {
      margin: 5px 0 0;
      color: #999;
      font-size: 11px;
    }

    .reviews-count {
      padding: 7px 10px;
      border-radius: 20px;
      background: #fff4e8;
      color: #c65a0a;
      font-size: 10px;
      font-weight: 750;
      white-space: nowrap;
    }

    .reviews-list {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 13px;
      padding: 16px;
    }

    .review-card {
      min-width: 0;
      padding: 17px;
      border: 1px solid #f0ece8;
      border-radius: 14px;
      background: linear-gradient(145deg, #fff, #fffaf6);
    }

    .review-card-top,
    .review-card-meta {
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 12px;
    }

    .review-customer {
      min-width: 0;
    }

    .review-customer strong {
      display: block;
      overflow: hidden;
      font-size: 12px;
      text-overflow: ellipsis;
      white-space: nowrap;
    }

    .review-customer span,
    .review-card-meta {
      color: #999;
      font-size: 10px;
    }

    .review-target {
      flex: 0 0 auto;
      padding: 5px 8px;
      border-radius: 20px;
      background: #eef7f2;
      color: #16835d;
      font-size: 9px;
      font-weight: 750;
    }

    .review-stars {
      margin-top: 12px;
      color: #f4a723;
      font-size: 16px;
      letter-spacing: 2px;
    }

    .review-comment {
      min-height: 38px;
      margin: 7px 0 12px;
      color: #4b4540;
      font-size: 12px;
      line-height: 1.6;
      overflow-wrap: anywhere;
      white-space: pre-wrap;
    }

    .review-card-meta {
      padding-top: 10px;
      border-top: 1px solid #f1ece7;
    }

    .reviews-empty {
      grid-column: 1 / -1;
      padding: 42px 18px;
      color: #999;
      font-size: 12px;
      text-align: center;
    }

    .chart-live-note {
      margin: 9px 0 0;
      color: #999;
      font-size: 9px;
      line-height: 1.5;
    }

    .nav-badge {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      margin-left: auto;
      padding: 0 6px;
      min-width: 18px;
      height: 18px;
      border-radius: 999px;
      background: var(--orange);
      color: #fff;
      font-size: 11px;
      font-weight: 800;
      line-height: 18px;
      text-align: center;
      box-sizing: border-box;
      flex-shrink: 0;
      white-space: nowrap;
      animation: badge-pulse 1.8s infinite;
    }

    @keyframes badge-pulse {
      0%, 100% {
        transform: scale(1);
        box-shadow: 0 2px 6px rgba(239, 68, 68, 0.45);
      }
      50% {
        transform: scale(1.08);
        box-shadow: 0 4px 12px rgba(239, 68, 68, 0.7);
      }
    }

    .nav-badge-messages {
      background: linear-gradient(135deg, #ef4444, #dc2626);
      color: #fff;
      border-radius: 999px;
      font-size: 0.72rem;
      font-weight: 700;
      padding: 2px 7px;
      min-width: 18px;
      text-align: center;
      line-height: 1.2;
      box-shadow: 0 2px 6px rgba(239, 68, 68, 0.45);
      animation: badge-pulse 2s infinite ease-in-out;
    }

    .nav-item:hover .nav-badge {
      animation: none;
      transform: translateX(-2px) scale(1.09);
      filter: brightness(1.06);
      box-shadow: 0 4px 10px rgba(15, 23, 42, 0.16);
    }

    .nav-item > span:first-of-type {
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
      flex: 1;
    }

    .conv-unread-badge {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      background: linear-gradient(135deg, #ef4444, #dc2626);
      color: #fff;
      font-size: 0.72rem;
      font-weight: 700;
      min-width: 18px;
      height: 18px;
      line-height: 1;
      padding: 0 6px;
      border-radius: 999px;
      margin-left: 6px;
      box-shadow: 0 2px 6px rgba(239, 68, 68, 0.45);
    }

    .review-card.just-added {
      animation: review-pulse 3s ease-out;
      border-color: var(--orange);
    }

    @keyframes review-pulse {
      0% {
        transform: translateY(-4px) scale(1.01);
        box-shadow: 0 0 0 4px rgba(249, 115, 22, .25);
        border-color: var(--orange);
      }

      50% {
        box-shadow: 0 0 0 4px rgba(249, 115, 22, .15);
        border-color: var(--orange);
      }

      100% {
        transform: translateY(0) scale(1);
        box-shadow: none;
        border-color: #f0ece8;
      }
    }

    .new-tag {
      display: inline-block;
      margin-left: 6px;
      padding: 2px 6px;
      border-radius: 6px;
      background: var(--orange-pale);
      color: var(--orange-dark);
      font-size: 9px;
      font-weight: 800;
      vertical-align: middle;
    }

    @keyframes dashboard-enter {
      from {
        opacity: 0;
        transform: translateY(10px);
      }

      to {
        opacity: 1;
        transform: translateY(0);
      }
    }

    @keyframes modal-enter {
      from {
        opacity: 0;
        transform: translateY(8px) scale(.985);
      }

      to {
        opacity: 1;
        transform: translateY(0) scale(1);
      }
    }

    @keyframes dashboard-fade {
      from {
        opacity: 0;
      }

      to {
        opacity: 1;
      }
    }

    @media (max-width: 1080px) {
      .content {
        padding-right: 25px;
        padding-left: 25px;
      }

      .topbar {
        padding-right: 25px;
        padding-left: 25px;
      }

      .stats-grid {
        gap: 11px;
      }

      .stat-card {
        padding-right: 15px;
        padding-left: 15px;
      }

      .analytics-grid {
        grid-template-columns: minmax(0, 1.3fr) minmax(240px, .9fr);
        gap: 12px;
      }

      .analytics-card {
        padding: 18px;
      }

      .donut-content {
        gap: 13px;
      }

      .donut-chart {
        width: 128px;
        height: 128px;
      }

      .donut-chart::before {
        width: 82px;
        height: 82px;
      }
    }

    @media (max-width: 767px) {
      .topbar {
        min-height: 70px;
        padding: 11px 16px;
      }

      .content {
        padding-top: 26px;
      }

      .page-heading {
        min-height: 120px;
      }

      .analytics-grid {
        grid-template-columns: 1fr;
      }

      .donut-content {
        justify-content: flex-start;
      }

      .chat-inbox {
        grid-template-columns: 1fr;
      }

      .reviews-list {
        grid-template-columns: 1fr;
      }
    }

    @media (max-width: 560px) {
      .topbar {
        gap: 10px;
        padding: 10px 14px;
      }

      .topbar-right {
        gap: 8px;
      }

      .content {
        padding: 20px 14px 36px;
      }

      .page-heading {
        min-height: 0;
        align-items: flex-start;
        margin-bottom: 17px;
        padding: 21px 17px;
        border-radius: 16px;
      }

      .page-description {
        max-width: 250px;
        line-height: 1.55;
      }

      .page-heading>.primary-button {
        min-height: 38px;
        padding: 0 10px;
        font-size: 10px;
      }

      .stats-grid {
        gap: 9px;
        margin-bottom: 17px;
      }

      .stat-card {
        min-height: 132px;
        padding: 13px;
        border-radius: 13px;
      }

      .stat-value {
        font-size: 21px;
      }

      .stat-label {
        font-size: 10px;
      }

      .panel-heading {
        align-items: flex-start;
        padding: 17px 14px 13px;
      }

      .panel-filters {
        width: 130px;
      }

      .filter-select {
        width: 100%;
        min-width: 0;
      }

      th,
      td {
        padding-right: 12px;
        padding-left: 12px;
      }

      .table-footer {
        align-items: flex-start;
        flex-direction: column;
        padding: 12px 14px;
      }

      .pagination {
        align-self: flex-end;
      }

      .section-purpose {
        align-items: flex-start;
        gap: 12px;
        padding: 15px;
      }

      .section-purpose-metric {
        padding-left: 12px;
      }

      .section-purpose-metric strong {
        font-size: 17px;
      }

      .analytics-card {
        padding: 16px 14px;
        border-radius: 14px;
      }

      .donut-content {
        gap: 14px;
      }

      .donut-chart {
        width: 118px;
        height: 118px;
      }

      .donut-chart::before {
        width: 76px;
        height: 76px;
      }

      .donut-legend {
        gap: 8px;
      }

      .chat-inbox {
        min-height: 0;
        grid-template-columns: 1fr;
        max-height: none;
      }

      .chat-conversation-list {
        max-height: 220px;
      }

      .chat-thread {
        min-height: 440px;
      }

      .chat-thread-heading {
        flex-direction: column;
      }

      #chat-assistant-status {
        text-align: left;
      }

      .admin-chat-message {
        max-width: 90%;
      }

      .analytics-heading-main {
        flex-direction: column;
      }

      .chart-summary {
        width: 100%;
      }

      .chart-summary-item {
        flex: 1;
      }
    }

    @media (max-width: 400px) {
      .page-heading {
        flex-direction: column;
        gap: 12px;
      }

      .page-heading>.primary-button {
        align-self: flex-end;
      }

      .topbar-right,
      .top-search {
        min-width: 0;
      }

      .logout-button {
        white-space: nowrap;
      }

      .stat-icon {
        width: 32px;
        height: 32px;
      }

      .stat-value {
        font-size: 19px;
      }

      .section-purpose {
        flex-direction: column;
      }

      .section-purpose-metric {
        width: 100%;
        padding: 10px 0 0;
        border-top: 1px solid #f0e5db;
        border-left: 0;
        text-align: left;
      }

      .analytics-heading {
        flex-direction: column;
      }

      .donut-content {
        flex-direction: column;
      }

      .donut-legend {
        width: 100%;
      }
    }

    @media (prefers-reduced-motion: reduce) {
      html {
        scroll-behavior: auto;
      }

      .page-heading,
      .stat-card,
      .table-panel,
      dialog[open] {
        animation: none;
      }
    }

    /* === Best Seller & Giờ Vàng Configuration UI === */
    .bestseller-section {
      background: #fff;
      border-radius: 18px;
      padding: 24px;
      box-shadow: var(--shadow);
      border: 1px solid #f1f5f9;
    }

    .bs-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      border-bottom: 1px solid #e2e8f0;
      padding-bottom: 18px;
      margin-bottom: 22px;
      flex-wrap: wrap;
      gap: 14px;
    }

    .bs-header-title {
      font-size: 19px;
      font-weight: 800;
      color: #0f172a;
      margin: 0 0 4px;
      display: flex;
      align-items: center;
      gap: 10px;
    }

    .bs-header-icon {
      width: 36px;
      height: 36px;
      border-radius: 10px;
      background: linear-gradient(135deg, #fb923c, #ea580c);
      color: #fff;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 18px;
      box-shadow: 0 4px 12px rgba(234, 88, 12, 0.25);
      flex-shrink: 0;
    }

    .bs-header-desc {
      font-size: 13px;
      color: #64748b;
      margin: 0;
    }

    .bs-top-grid {
      display: grid;
      grid-template-columns: minmax(0, 1.08fr) minmax(0, 0.92fr);
      gap: 20px;
      margin-bottom: 26px;
      align-items: stretch;
    }

    .bs-panel-card {
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 14px;
      padding: 20px;
      display: flex;
      flex-direction: column;
    }

    .bs-panel-title {
      font-size: 15px;
      font-weight: 800;
      margin: 0 0 16px;
      color: #1e293b;
      display: flex;
      align-items: center;
      gap: 8px;
    }

    .bs-step-num {
      width: 24px;
      height: 24px;
      border-radius: 7px;
      background: #ffedd5;
      color: #c2410c;
      font-size: 12px;
      font-weight: 800;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
    }

    .bs-field {
      margin-bottom: 14px;
    }

    .bs-field:last-child {
      margin-bottom: 0;
    }

    .bs-label {
      display: block;
      font-size: 12.5px;
      font-weight: 700;
      color: #334155;
      margin-bottom: 6px;
    }

    .bs-input {
      width: 100%;
      padding: 10px 12px;
      border: 1px solid #cbd5e1;
      border-radius: 10px;
      font-size: 13.5px;
      color: #0f172a;
      background: #fff;
      transition: border-color .15s, box-shadow .15s;
    }

    .bs-input:focus {
      outline: none;
      border-color: var(--orange);
      box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.14);
    }

    .bs-toggle-row {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      padding: 11px 14px;
      background: #fff;
      border: 1px solid #e2e8f0;
      border-radius: 10px;
      cursor: pointer;
      user-select: none;
    }

    .bs-toggle-label {
      font-size: 13.5px;
      font-weight: 700;
      color: #0f172a;
    }

    .bs-toggle-sub {
      display: block;
      font-size: 11.5px;
      color: #64748b;
      font-weight: 500;
      margin-top: 2px;
    }

    .bs-switch {
      position: relative;
      display: inline-flex;
      width: 44px;
      height: 24px;
      flex-shrink: 0;
    }

    .bs-switch input {
      opacity: 0;
      width: 0;
      height: 0;
      position: absolute;
    }

    .bs-switch-slider {
      position: absolute;
      inset: 0;
      background: #cbd5e1;
      border-radius: 999px;
      transition: background .2s;
    }

    .bs-switch-slider::before {
      content: "";
      position: absolute;
      width: 18px;
      height: 18px;
      left: 3px;
      top: 3px;
      background: #fff;
      border-radius: 50%;
      box-shadow: 0 1px 3px rgba(0, 0, 0, .2);
      transition: transform .2s;
    }

    .bs-switch input:checked + .bs-switch-slider {
      background: var(--orange-dark);
    }

    .bs-switch input:checked + .bs-switch-slider::before {
      transform: translateX(20px);
    }

    .bs-datetime-split {
      display: grid;
      grid-template-columns: 1.25fr 0.95fr;
      gap: 10px;
    }

    .bs-preset-row {
      display: flex;
      gap: 7px;
      margin-top: 10px;
      flex-wrap: wrap;
    }

    .bs-preset-btn,
    .bs-action-btn {
      padding: 6px 11px;
      border-radius: 8px;
      border: 1px solid #fed7aa;
      background: #fff7ed;
      color: #c2410c;
      font-size: 12px;
      font-weight: 700;
      transition: all .15s;
      display: inline-flex;
      align-items: center;
      gap: 5px;
    }

    .bs-preset-btn:hover,
    .bs-action-btn:hover {
      background: #ffedd5;
      border-color: #fb923c;
    }

    .bs-preset-btn.is-active {
      background: #ea580c;
      border-color: #ea580c;
      color: #fff;
      box-shadow: 0 3px 10px rgba(234, 88, 12, 0.25);
    }

    .bs-action-btn.is-secondary {
      background: #fff;
      border-color: #cbd5e1;
      color: #475569;
    }

    .bs-action-btn.is-secondary:hover {
      background: #f1f5f9;
      border-color: #94a3b8;
    }

    /* Live Preview: Homepage Orange Board Replica */
    .bs-preview-wrap {
      background: #fff7ed;
      border: 1.5px dashed #fdba74;
      border-radius: 14px;
      padding: 20px;
      display: flex;
      flex-direction: column;
    }

    .bs-preview-board {
      background: radial-gradient(circle at 10% 18%, rgba(255, 255, 255, 0.16) 0%, transparent 40%),
        radial-gradient(circle at 90% 82%, rgba(255, 255, 255, 0.16) 0%, transparent 45%),
        linear-gradient(135deg, #f97316 0%, #ea580c 52%, #c2410c 100%);
      border-radius: 16px;
      padding: 18px;
      color: #fff;
      box-shadow: 0 12px 28px rgba(234, 88, 12, 0.25);
      display: flex;
      flex-direction: column;
      gap: 14px;
      flex: 1;
    }

    .bs-preview-top {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      flex-wrap: wrap;
      gap: 10px;
    }

    .bs-preview-title-row {
      display: flex;
      align-items: center;
      gap: 8px;
      flex-wrap: wrap;
      margin-bottom: 4px;
    }

    .bs-preview-title {
      font-size: 16px;
      font-weight: 900;
      color: #fff;
      line-height: 1.3;
    }

    .bs-preview-badge {
      background: rgba(255, 255, 255, 0.24);
      border: 1px solid rgba(255, 255, 255, 0.45);
      color: #fff;
      font-size: 10px;
      font-weight: 800;
      padding: 3px 9px;
      border-radius: 999px;
      text-transform: uppercase;
      letter-spacing: 0.4px;
      white-space: nowrap;
    }

    .bs-preview-subtitle {
      color: rgba(255, 255, 255, 0.92);
      font-size: 12px;
      display: block;
      line-height: 1.45;
    }

    .bs-preview-timer {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      background: rgba(0, 0, 0, 0.24);
      border: 1px solid rgba(255, 255, 255, 0.28);
      padding: 6px 10px;
      border-radius: 10px;
      font-size: 11.5px;
      font-weight: 700;
      color: #fff;
    }

    .bs-preview-digit {
      background: #fff;
      color: #ea580c;
      font-weight: 900;
      padding: 2px 6px;
      border-radius: 5px;
      min-width: 24px;
      text-align: center;
      font-variant-numeric: tabular-nums;
    }

    .bs-preview-products {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 8px;
    }

    .bs-preview-mini-card {
      background: #fff;
      color: #0f172a;
      border-radius: 10px;
      padding: 8px;
      display: flex;
      align-items: center;
      gap: 8px;
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.12);
      min-width: 0;
    }

    .bs-preview-mini-card img {
      width: 38px;
      height: 38px;
      border-radius: 7px;
      object-fit: cover;
      flex-shrink: 0;
    }

    .bs-preview-mini-info {
      min-width: 0;
      flex: 1;
    }

    .bs-preview-mini-name {
      display: block;
      font-size: 11.5px;
      font-weight: 700;
      color: #0f172a;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .bs-preview-mini-price {
      font-size: 11px;
      font-weight: 800;
      color: #ea580c;
    }

    .bs-preview-footer {
      margin-top: auto;
      padding-top: 10px;
      border-top: 1px solid rgba(255, 255, 255, 0.22);
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 12px;
      font-size: 12px;
      color: rgba(255, 255, 255, 0.94);
    }

    .bs-preview-count-pill {
      display: inline-flex;
      align-items: center;
      gap: 4px;
      white-space: nowrap;
      flex-shrink: 0;
      background: #fff;
      color: #ea580c;
      font-weight: 800;
      padding: 4px 12px;
      border-radius: 999px;
      font-size: 12px;
      line-height: 1.2;
    }

    /* Section 3: Product Picker */
    .bs-picker-head {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 14px;
      flex-wrap: wrap;
      gap: 12px;
    }

    .bs-picker-controls {
      display: flex;
      align-items: center;
      gap: 8px;
      flex-wrap: wrap;
    }

    .bs-search-box {
      position: relative;
      display: flex;
      align-items: center;
    }

    .bs-search-box input {
      padding: 8px 12px 8px 32px;
      border: 1px solid #cbd5e1;
      border-radius: 9px;
      font-size: 13px;
      width: 220px;
      background: #fff;
    }

    .bs-search-box input:focus {
      outline: none;
      border-color: var(--orange);
      box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.14);
    }

    .bs-search-icon {
      position: absolute;
      left: 10px;
      color: #94a3b8;
      font-size: 13px;
      pointer-events: none;
    }

    .bs-filter-tabs {
      display: inline-flex;
      background: #f1f5f9;
      padding: 3px;
      border-radius: 9px;
      gap: 2px;
    }

    .bs-filter-tab {
      border: 0;
      background: transparent;
      color: #64748b;
      font-size: 12px;
      font-weight: 700;
      padding: 5px 10px;
      border-radius: 7px;
      transition: all .15s;
    }

    .bs-filter-tab.is-active {
      background: #fff;
      color: #ea580c;
      box-shadow: 0 1px 3px rgba(0, 0, 0, .08);
    }

    .bs-product-scroll {
      max-height: 440px;
      overflow-y: auto;
      border: 1px solid #e2e8f0;
      border-radius: 14px;
      padding: 14px;
      background: #f8fafc;
    }

    .bs-product-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(265px, 1fr));
      gap: 11px;
    }

    .bs-prod-card {
      display: flex;
      align-items: center;
      gap: 11px;
      padding: 10px 12px;
      border: 1.5px solid #e2e8f0;
      background: #fff;
      border-radius: 12px;
      cursor: pointer;
      transition: transform .15s, border-color .15s, background .15s, box-shadow .15s;
    }

    .bs-prod-card:hover {
      border-color: #fdba74;
      transform: translateY(-1px);
      box-shadow: 0 4px 12px rgba(15, 23, 42, 0.05);
    }

    .bs-prod-card.is-selected {
      border-color: #ea580c;
      background: #fff7ed;
      box-shadow: 0 4px 14px rgba(234, 88, 12, 0.12);
    }

    .bs-prod-checkbox {
      width: 18px;
      height: 18px;
      accent-color: #ea580c;
      flex-shrink: 0;
      cursor: pointer;
    }

    .bs-prod-thumb {
      width: 50px;
      height: 50px;
      border-radius: 9px;
      object-fit: cover;
      flex-shrink: 0;
      border: 1px solid #e2e8f0;
      background: #f1f5f9;
    }

    .bs-prod-info {
      min-width: 0;
      flex: 1;
    }

    .bs-prod-name {
      display: block;
      font-size: 13px;
      font-weight: 700;
      color: #0f172a;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
      margin-bottom: 2px;
    }

    .bs-prod-price {
      font-size: 12.5px;
      font-weight: 800;
      color: #ea580c;
    }

    @media (max-width: 1024px) {
      .bs-top-grid {
        grid-template-columns: 1fr;
      }
    }

    @media (max-width: 600px) {
      .bestseller-section {
        padding: 16px;
      }

      .bs-datetime-split,
      .bs-preview-products {
        grid-template-columns: 1fr;
      }

      .bs-search-box,
      .bs-search-box input {
        width: 100%;
      }
    }

    /* === Bulk Original-Price Discount Controls in Admin === */
    .bulk-discount-panel {
      background: linear-gradient(135deg, #fffaf5 0%, #ffffff 70%);
      border: 1.5px solid #fed7aa;
      border-radius: 14px;
      padding: 14px 18px;
      margin: 14px 0 18px;
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 12px 16px;
      box-shadow: 0 4px 14px rgba(234, 88, 12, 0.06);
    }

    .table-panel .bulk-discount-panel {
      margin: 0 20px 14px;
    }

    .bulk-discount-info {
      display: flex;
      align-items: center;
      gap: 10px;
      min-width: 220px;
    }

    .bulk-discount-icon {
      width: 36px;
      height: 36px;
      border-radius: 10px;
      background: linear-gradient(135deg, #f97316, #ea580c);
      color: #ffffff;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
      box-shadow: 0 4px 10px rgba(234, 88, 12, 0.24);
    }

    .bulk-discount-info strong {
      display: block;
      font-size: 13.5px;
      font-weight: 800;
      color: #0f172a;
    }

    .bulk-discount-info > div > span {
      display: block;
      font-size: 12px;
      color: #64748b;
      margin-top: 2px;
    }

    .bulk-discount-controls {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 8px;
    }

    .bulk-preset-group {
      display: inline-flex;
      align-items: center;
      gap: 5px;
      background: #fff;
      border: 1px solid #fed7aa;
      border-radius: 10px;
      padding: 3px;
    }

    .bulk-preset-pill {
      height: 28px;
      padding: 0 9px;
      border: 0;
      border-radius: 7px;
      background: transparent;
      color: #475569;
      font-size: 12px;
      font-weight: 700;
      cursor: pointer;
      transition: background .15s ease, color .15s ease, transform .12s ease;
    }

    .bulk-preset-pill:hover {
      background: #fff7ed;
      color: #ea580c;
    }

    .bulk-preset-pill.is-active,
    .bulk-preset-pill:active {
      background: #ea580c;
      color: #ffffff;
      transform: scale(0.96);
    }

    .bulk-pct-input {
      width: 68px;
      height: 34px;
      padding: 0 8px;
      border: 1.5px solid #e2e8f0;
      border-radius: 9px;
      font-size: 12.5px;
      font-weight: 700;
      color: #0f172a;
      background: #ffffff;
    }

    .bulk-pct-input:focus {
      outline: none;
      border-color: #f97316;
      box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.14);
    }

    .bulk-select {
      height: 34px;
      padding: 0 10px;
      border: 1.5px solid #e2e8f0;
      border-radius: 9px;
      font-size: 12px;
      font-weight: 600;
      color: #334155;
      background: #ffffff;
      cursor: pointer;
    }

    .bulk-select:hover {
      border-color: #fdba74;
    }

    .bulk-apply-btn {
      height: 34px;
      padding: 0 14px;
      border: 1px solid #ea580c;
      border-radius: 9px;
      background: linear-gradient(135deg, #f97316, #ea580c);
      color: #ffffff;
      font-size: 12.5px;
      font-weight: 700;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      box-shadow: 0 3px 10px rgba(234, 88, 12, 0.22);
      transition: background .15s ease, transform .12s ease, box-shadow .15s ease;
    }

    .bulk-apply-btn:hover:not(:disabled) {
      background: linear-gradient(135deg, #ea580c, #c2410c);
      transform: translateY(-1px);
      box-shadow: 0 6px 14px rgba(194, 65, 12, 0.3);
    }

    .bulk-apply-btn:active:not(:disabled) {
      background: #9a3412;
      border-color: #9a3412;
      transform: translateY(1px) scale(0.97);
    }

    .bulk-clear-btn {
      height: 34px;
      padding: 0 12px;
      border: 1.5px solid #e2e8f0;
      border-radius: 9px;
      background: #ffffff;
      color: #64748b;
      font-size: 12px;
      font-weight: 700;
      cursor: pointer;
      transition: all .15s ease;
    }

    .bulk-clear-btn:hover:not(:disabled) {
      border-color: #fca5a5;
      background: #fef2f2;
      color: #dc2626;
    }

    .bulk-clear-btn:active:not(:disabled) {
      background: #fee2e2;
      transform: scale(0.97);
    }

    .cell-discount-badge {
      display: inline-flex;
      align-items: center;
      padding: 1px 6px;
      border-radius: 999px;
      background: #fff7ed;
      border: 1px solid #fdba74;
      color: #ea580c;
      font-size: 10.5px;
      font-weight: 800;
      line-height: 1.4;
    }

    /* === Milestone 4: Membership & Dynamic Loyalty Styles === */
    .membership-section,
    /* =========================================================================
       VOUCHER MANAGEMENT SUITE (ISOLATED MODERN ORANGE - WHITE SAAS UI)
       ========================================================================= */
    .vouchers-section {
      background: linear-gradient(180deg, #fffaf5 0%, #ffffff 140px);
      border-radius: 20px;
      padding: 24px;
      box-shadow: 0 10px 30px rgba(15, 23, 42, 0.05);
      border: 1px solid #fed7aa;
    }
    .vouchers-section .bs-header {
      padding-bottom: 16px;
      border-bottom: 1px solid #f1f5f9;
      margin-bottom: 18px !important;
    }

    /* Voucher Admin Bento KPI Cards */
    .vc-kpi-grid {
      display: grid;
      grid-template-columns: repeat(5, minmax(0, 1fr));
      gap: 14px;
      margin: 0 0 20px;
    }
    @media (max-width: 1260px) {
      .vc-kpi-grid {
        grid-template-columns: repeat(auto-fit, minmax(185px, 1fr));
      }
    }
    .vc-kpi-card {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      padding: 16px;
      display: flex;
      align-items: center;
      gap: 13px;
      box-shadow: 0 4px 14px rgba(15, 23, 42, 0.03);
      transition: transform 0.22s cubic-bezier(0.16, 1, 0.3, 1),
                  box-shadow 0.22s cubic-bezier(0.16, 1, 0.3, 1),
                  border-color 0.22s ease;
      position: relative;
      overflow: hidden;
      min-width: 0;
    }
    .vc-kpi-card:hover {
      transform: translateY(-4px);
      box-shadow: 0 14px 28px rgba(234, 88, 12, 0.12), 0 4px 12px rgba(15, 23, 42, 0.05);
      border-color: #fb923c;
    }
    .vc-kpi-card::after {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      height: 3px;
      background: linear-gradient(90deg, #f97316, #ea580c);
    }
    .vc-kpi-card.kpi-active::after { background: linear-gradient(90deg, #22c55e, #16a34a); }
    .vc-kpi-card.kpi-usage::after { background: linear-gradient(90deg, #38bdf8, #0284c7); }
    .vc-kpi-card.kpi-disc::after { background: linear-gradient(90deg, #fb923c, #ea580c); }
    .vc-kpi-card.kpi-bday::after { background: linear-gradient(90deg, #fbbf24, #d97706); }
    .vc-kpi-icon {
      width: 44px;
      height: 44px;
      border-radius: 12px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 21px;
      flex-shrink: 0;
      background: #fff7ed;
      border: 1px solid #fed7aa;
      transition: transform 0.22s ease;
    }
    .vc-kpi-card:hover .vc-kpi-icon {
      transform: scale(1.06);
    }
    .vc-kpi-card.kpi-active .vc-kpi-icon { background: #dcfce7; border-color: #bbf7d0; }
    .vc-kpi-card.kpi-usage .vc-kpi-icon { background: #e0f2fe; border-color: #bae6fd; }
    .vc-kpi-card.kpi-disc .vc-kpi-icon { background: #fff7ed; border-color: #fed7aa; }
    .vc-kpi-card.kpi-bday .vc-kpi-icon { background: #fef3c7; border-color: #fde68a; }
    .vc-kpi-content { flex: 1; min-width: 0; }
    .vc-kpi-label {
      font-size: 11.5px;
      font-weight: 700;
      color: #64748b;
      margin-bottom: 3px;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .vc-kpi-val {
      font-size: 1.35rem;
      font-weight: 900;
      color: #0f172a;
      line-height: 1.15;
      font-variant-numeric: tabular-nums;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .vc-kpi-sub {
      font-size: 11px;
      color: #94a3b8;
      margin-top: 3px;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    /* Quick Category/Scope Filter Pills */
    .vc-quick-tabs {
      display: flex;
      align-items: center;
      gap: 8px;
      flex-wrap: wrap;
      padding-bottom: 12px;
      border-bottom: 1px dashed #e2e8f0;
    }
    .vc-quick-tab {
      height: 33px;
      padding: 0 13px;
      border-radius: 999px;
      border: 1px solid #e2e8f0;
      background: #f8fafc;
      color: #475569;
      font-size: 12px;
      font-weight: 700;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      transition: all 0.16s ease;
    }
    .vc-quick-tab:hover {
      background: #fff7ed;
      border-color: #fdba74;
      color: #c2410c;
      transform: translateY(-1.5px);
      box-shadow: 0 4px 10px rgba(234, 88, 12, 0.12);
    }
    .vc-quick-tab.active {
      background: linear-gradient(135deg, #f97316, #ea580c);
      border-color: #ea580c;
      color: #ffffff;
      box-shadow: 0 4px 12px rgba(234, 88, 12, 0.24);
    }

    /* Toolbar Card */
    .vc-toolbar-card {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      padding: 14px 16px;
      margin-bottom: 18px;
      box-shadow: 0 4px 16px rgba(15, 23, 42, 0.03);
      display: flex;
      flex-direction: column;
      gap: 12px;
    }
    .vc-toolbar-main {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      flex-wrap: wrap;
    }
    .vc-toolbar-filters {
      display: flex;
      align-items: center;
      gap: 8px;
      flex-wrap: wrap;
      flex: 1;
      min-width: 260px;
    }
    .vc-toolbar-actions {
      display: flex;
      align-items: center;
      gap: 8px;
      flex-wrap: wrap;
      justify-content: flex-end;
    }

    .vc-search-box-wrap {
      position: relative;
      display: flex;
      align-items: center;
      min-width: 200px;
      flex: 1;
      max-width: 270px;
    }
    .vc-search-icon {
      position: absolute;
      left: 12px;
      color: #94a3b8;
      pointer-events: none;
      display: flex;
      align-items: center;
    }
    .vc-search-input {
      width: 100%;
      height: 38px;
      padding: 0 32px 0 35px;
      background: #f8fafc;
      border: 1.5px solid #e2e8f0;
      border-radius: 10px;
      font-size: 12.5px;
      font-weight: 500;
      color: #1e293b;
      outline: none;
      transition: all 0.2s ease;
    }
    .vc-search-input::placeholder { color: #94a3b8; }
    .vc-search-input:hover {
      background: #ffffff;
      border-color: #cbd5e1;
    }
    .vc-search-input:focus {
      background: #ffffff;
      border-color: #f97316;
      box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.12);
    }
    .vc-search-clear {
      position: absolute;
      right: 8px;
      background: #e2e8f0;
      border: none;
      cursor: pointer;
      color: #64748b;
      width: 18px;
      height: 18px;
      font-size: 10px;
      font-weight: 900;
      display: none;
      align-items: center;
      justify-content: center;
      border-radius: 50%;
    }
    .vc-search-clear:hover { color: #fff; background: #ef4444; }

    .vc-select-wrap {
      position: relative;
      display: inline-flex;
      align-items: center;
    }
    .vc-select-icon {
      position: absolute;
      left: 10px;
      pointer-events: none;
      font-size: 12.5px;
      z-index: 1;
    }
    .vc-select-chevron {
      position: absolute;
      right: 10px;
      color: #64748b;
      pointer-events: none;
      display: flex;
      z-index: 1;
    }
    .vc-custom-select {
      height: 38px;
      padding: 0 28px 0 30px;
      background: #f8fafc;
      border: 1.5px solid #e2e8f0;
      border-radius: 10px;
      font-size: 12px;
      font-weight: 600;
      color: #334155;
      outline: none;
      cursor: pointer;
      appearance: none;
      -webkit-appearance: none;
      white-space: nowrap;
      transition: all 0.18s ease;
    }
    .vc-custom-select:hover {
      background: #fffaf5;
      border-color: #fdba74;
      transform: translateY(-1px);
      box-shadow: 0 4px 10px rgba(234, 88, 12, 0.08);
    }
    .vc-custom-select:focus {
      background: #fff;
      border-color: #f97316;
      box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.12);
    }
    .vc-custom-select.is-active-filter {
      border-color: #f97316;
      background: #fff7ed;
      color: #ea580c;
      font-weight: 700;
    }

    .vc-btn-reset-filters {
      height: 38px;
      padding: 0 12px;
      background: #f1f5f9;
      border: 1px solid #e2e8f0;
      border-radius: 10px;
      color: #64748b;
      font-size: 12px;
      font-weight: 700;
      display: inline-flex;
      align-items: center;
      gap: 5px;
      cursor: pointer;
      transition: all 0.18s ease;
    }
    .vc-btn-reset-filters:hover {
      background: #e2e8f0;
      color: #0f172a;
      transform: translateY(-1px);
    }

    .vc-btn-bday {
      height: 38px;
      padding: 0 14px;
      background: #fff7ed;
      border: 1.5px solid #fed7aa;
      border-radius: 10px;
      color: #c2410c;
      font-size: 12px;
      font-weight: 750;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      cursor: pointer;
      white-space: nowrap;
      transition: all 0.18s ease;
    }
    .vc-btn-bday:hover {
      background: #ffedd5;
      border-color: #f97316;
      transform: translateY(-1.5px);
      box-shadow: 0 6px 14px rgba(234, 88, 12, 0.16);
    }
    .vc-btn-bday:disabled { opacity: 0.6; cursor: not-allowed; }

    .vc-btn-create {
      height: 38px;
      padding: 0 16px;
      background: linear-gradient(135deg, #f97316 0%, #ea580c 100%);
      border: none;
      border-radius: 10px;
      color: #ffffff;
      font-size: 12.5px;
      font-weight: 800;
      display: inline-flex;
      align-items: center;
      gap: 7px;
      cursor: pointer;
      box-shadow: 0 4px 14px rgba(234, 88, 12, 0.28);
      white-space: nowrap;
      transition: all 0.18s ease;
    }
    .vc-btn-create:hover {
      transform: translateY(-2px);
      box-shadow: 0 10px 22px rgba(234, 88, 12, 0.36);
    }
    .vc-btn-create .vc-plus-badge {
      width: 18px;
      height: 18px;
      background: rgba(255, 255, 255, 0.25);
      border-radius: 5px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 12px;
      font-weight: 900;
    }

    /* Modern SaaS Voucher Table Card (Scoped strictly to .vc-table-card / #vouchers-table) */
    .vc-table-card {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      box-shadow: 0 4px 18px rgba(15, 23, 42, 0.04);
      overflow: hidden;
    }
    .vc-table-meta-bar {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      padding: 12px 18px;
      background: #f8fafc;
      border-bottom: 1px solid #e2e8f0;
      font-size: 12px;
      color: #64748b;
      font-weight: 600;
    }
    #vouchers-table {
      width: 100%;
      border-collapse: collapse;
    }
    #vouchers-table thead th {
      padding: 12px 15px;
      background: #f8fafc;
      color: #475569;
      font-size: 11px;
      font-weight: 800;
      letter-spacing: 0.45px;
      text-transform: uppercase;
      border-bottom: 1px solid #e2e8f0;
      white-space: nowrap;
    }
    #vouchers-table tbody td {
      padding: 14px 15px;
      font-size: 12.5px;
      color: #334155;
      border-top: 1px solid #f1f5f9;
      vertical-align: middle;
      white-space: normal;
      font-variant-numeric: tabular-nums;
    }
    #vouchers-table tbody tr {
      transition: background-color 0.16s ease;
    }
    #vouchers-table tbody tr:hover {
      background: #fffaf5;
    }
    #vouchers-table .action-button {
      border-radius: 9px;
      transition: all 0.16s ease;
    }
    #vouchers-table .action-button:hover {
      transform: translateY(-1.5px);
      box-shadow: 0 4px 10px rgba(15, 23, 42, 0.08);
    }
    .vc-cell-title-wrap {
      min-width: 210px;
      max-width: 310px;
    }
    .vc-cell-title {
      display: block;
      font-size: 13px;
      font-weight: 800;
      color: #0f172a;
      line-height: 1.35;
      margin-bottom: 2px;
    }
    .vc-cell-desc {
      display: -webkit-box;
      -webkit-line-clamp: 2;
      -webkit-box-orient: vertical;
      overflow: hidden;
      font-size: 11.5px;
      color: #64748b;
      line-height: 1.4;
    }
    .vc-scope-chip {
      display: inline-flex;
      align-items: center;
      gap: 4px;
      margin-top: 5px;
      padding: 2px 8px;
      border-radius: 6px;
      font-size: 11px;
      font-weight: 700;
    }
    .vc-scope-chip.is-specific {
      background: #eff6ff;
      color: #1d4ed8;
      border: 1px solid #bfdbfe;
    }
    .vc-scope-chip.is-all {
      background: #f8fafc;
      color: #475569;
      border: 1px solid #e2e8f0;
    }
    .vc-copy-pill {
      display: inline-flex;
      align-items: center;
      gap: 5px;
      font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
      font-weight: 800;
      color: #ea580c;
      background: #fff7ed;
      border: 1px solid #fed7aa;
      padding: 4px 9px;
      border-radius: 7px;
      font-size: 12px;
      letter-spacing: 0.4px;
      cursor: pointer;
      white-space: nowrap;
      transition: all 0.15s ease;
    }
    .vc-copy-pill:hover {
      background: #ffedd5;
      border-color: #f97316;
      transform: translateY(-1.5px);
      box-shadow: 0 4px 10px rgba(234, 88, 12, 0.14);
    }
    .vc-status-pill {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 4px 10px;
      border-radius: 999px;
      font-size: 11.5px;
      font-weight: 750;
      white-space: nowrap;
    }
    .vc-status-pill.is-active {
      background: #dcfce7;
      color: #15803d;
      border: 1px solid #bbf7d0;
    }
    .vc-status-pill.is-locked {
      background: #fee2e2;
      color: #b91c1c;
      border: 1px solid #fecaca;
    }
    .status-pulse-dot {
      display: inline-block;
      width: 7px;
      height: 7px;
      border-radius: 50%;
      flex-shrink: 0;
    }
    .status-pulse-dot.dot-active {
      background: #16a34a;
      box-shadow: 0 0 0 2px rgba(22, 163, 74, 0.25);
      animation: vcPulse 2s infinite;
    }
    .status-pulse-dot.dot-locked { background: #dc2626; }
    @keyframes vcPulse {
      0% { box-shadow: 0 0 0 0 rgba(22, 163, 74, 0.4); }
      70% { box-shadow: 0 0 0 5px rgba(22, 163, 74, 0); }
      100% { box-shadow: 0 0 0 0 rgba(22, 163, 74, 0); }
    }

    /* Voucher Create / Edit Dialog (Styled Controls & Preview) */
    #voucher-admin-dialog {
      width: min(740px, calc(100vw - 28px));
      max-width: 740px;
      max-height: 90vh;
      border-radius: 20px;
      border: 1px solid #fed7aa;
      box-shadow: 0 25px 65px rgba(15, 23, 42, 0.24);
      padding: 0;
      overflow: hidden;
      background: #ffffff;
    }
    #voucher-admin-dialog .vc-dialog-head {
      background: linear-gradient(135deg, #fff7ed 0%, #ffffff 90%);
      padding: 18px 22px;
      border-bottom: 1.5px solid #fed7aa;
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 12px;
    }
    #voucher-admin-dialog .vc-dialog-body {
      padding: 20px 22px;
      display: flex;
      flex-direction: column;
      gap: 15px;
      max-height: calc(90vh - 148px);
      overflow-y: auto;
    }
    #voucher-admin-dialog .vc-dialog-footer {
      padding: 14px 22px;
      background: #f8fafc;
      border-top: 1px solid #e2e8f0;
      display: flex;
      justify-content: flex-end;
      gap: 10px;
    }
    #voucher-admin-dialog .form-control {
      width: 100%;
      height: 38px;
      padding: 0 12px;
      border: 1.5px solid #e2e8f0;
      border-radius: 10px;
      background: #f8fafc;
      color: #0f172a;
      font-size: 13px;
      font-weight: 500;
      outline: none;
      transition: all 0.16s ease;
    }
    #voucher-admin-dialog textarea.form-control {
      height: auto;
      padding: 9px 12px;
      resize: vertical;
      line-height: 1.45;
    }
    #voucher-admin-dialog .form-control:focus {
      background: #ffffff;
      border-color: #f97316;
      box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.14);
    }
    #voucher-admin-dialog .vc-btn-outline {
      height: 38px;
      padding: 0 14px;
      border-radius: 10px;
      border: 1.5px solid #cbd5e1;
      background: #ffffff;
      color: #334155;
      font-size: 12.5px;
      font-weight: 700;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      white-space: nowrap;
      transition: all 0.16s ease;
    }
    #voucher-admin-dialog .vc-btn-outline:hover {
      background: #fff7ed;
      border-color: #fdba74;
      color: #c2410c;
    }
    #voucher-admin-dialog .vc-btn-primary {
      height: 38px;
      padding: 0 20px;
      border-radius: 10px;
      border: none;
      background: linear-gradient(135deg, #f97316 0%, #ea580c 100%);
      color: #ffffff;
      font-size: 13px;
      font-weight: 800;
      cursor: pointer;
      box-shadow: 0 4px 14px rgba(234, 88, 12, 0.28);
      display: inline-flex;
      align-items: center;
      gap: 6px;
      transition: all 0.16s ease;
    }
    #voucher-admin-dialog .vc-btn-primary:hover {
      transform: translateY(-1px);
      box-shadow: 0 6px 18px rgba(234, 88, 12, 0.36);
    }
    .vc-cat-chip {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      font-size: 12px;
      font-weight: 650;
      background: #ffffff;
      color: #334155;
      border: 1.5px solid #cbd5e1;
      padding: 5px 10px;
      border-radius: 8px;
      cursor: pointer;
      transition: all 0.15s ease;
    }
    .vc-cat-chip:has(input:checked) {
      background: #fff7ed;
      border-color: #f97316;
      color: #c2410c;
    }

    /* Modal Visual Type Selector */
    .vc-type-selector {
      display: grid;
      grid-template-columns: repeat(4, 1fr);
      gap: 10px;
    }
    .vc-type-card {
      border: 1.5px solid #e2e8f0;
      border-radius: 12px;
      padding: 10px 8px;
      text-align: center;
      cursor: pointer;
      background: #ffffff;
      transition: all 0.18s ease;
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 4px;
    }
    .vc-type-card:hover { border-color: #fb923c; background: #fff7ed; }
    .vc-type-card.active {
      border-color: #ea580c;
      background: #fff7ed;
      box-shadow: 0 4px 12px rgba(234, 88, 12, 0.14);
    }
    .vc-type-card .vc-type-icon { font-size: 20px; line-height: 1; }
    .vc-type-card .vc-type-title { font-size: 12px; font-weight: 800; color: #1e293b; }
    .vc-type-card.active .vc-type-title { color: #ea580c; }
    .vc-type-card .vc-type-desc { font-size: 10.5px; color: #64748b; }

    /* Modal Live Ticket Preview */
    .vc-live-preview-box {
      background: #fffaf5;
      border: 1.5px dashed #fed7aa;
      border-radius: 14px;
      padding: 12px 14px;
      display: flex;
      flex-direction: column;
      gap: 8px;
    }
    .vc-live-preview-head {
      font-size: 11px;
      font-weight: 800;
      color: #9a3412;
      text-transform: uppercase;
      letter-spacing: 0.4px;
    }
    .vc-preview-ticket {
      display: flex;
      background: #ffffff;
      border: 1.5px solid #fed7aa;
      border-radius: 12px;
      overflow: hidden;
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.04);
    }
    .vc-prev-stub {
      width: 98px;
      flex-shrink: 0;
      background: linear-gradient(135deg, #f97316, #ea580c);
      color: #fff;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      padding: 10px 8px;
      text-align: center;
      border-right: 2px dashed #fed7aa;
    }
    .vc-prev-body {
      flex: 1;
      padding: 10px 14px;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      min-width: 0;
    }

    /* --- WEBSITE STATISTICS & ANALYTICS SUITE (BÁO CÁO & THỐNG KÊ) --- */
    .st-section {
      background: linear-gradient(180deg, #f8fafc 0%, #ffffff 180px);
      border-radius: 22px;
      padding: 24px;
      border: 1px solid #e2e8f0;
      box-shadow: 0 10px 30px rgba(15, 23, 42, 0.04);
    }

    .st-header {
      display: flex;
      justify-content: space-between;
      align-items: flex-end;
      flex-wrap: wrap;
      gap: 1rem;
      padding-bottom: 18px;
      margin-bottom: 20px;
      border-bottom: 1px solid #e2e8f0;
    }

    .st-eyebrow {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      font-size: 11px;
      font-weight: 800;
      letter-spacing: 0.06em;
      text-transform: uppercase;
      color: #059669;
      background: #ecfdf5;
      border: 1px solid #a7f3d0;
      padding: 3px 10px;
      border-radius: 999px;
      margin-bottom: 8px;
    }

    .st-toolbar {
      display: flex;
      gap: 8px;
      flex-wrap: wrap;
      align-items: center;
      background: #f8fafc;
      padding: 6px 8px;
      border: 1px solid #e2e8f0;
      border-radius: 14px;
      box-shadow: 0 2px 10px rgba(15, 23, 42, 0.03);
    }

    .st-date-group {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      background: #ffffff;
      border: 1.5px solid #e2e8f0;
      border-radius: 10px;
      padding: 0 10px;
      height: 36px;
    }

    .st-date-label {
      font-size: 11.5px;
      font-weight: 700;
      color: #64748b;
      user-select: none;
    }

    .st-date-sep {
      color: #94a3b8;
      font-weight: 700;
      font-size: 12px;
    }

    .st-date-group input[type="date"] {
      border: none !important;
      box-shadow: none !important;
      background: transparent;
      font-size: 12.5px;
      font-weight: 600;
      color: #1e293b;
      padding: 0;
      height: 32px;
      width: 122px;
    }

    .st-control-input {
      height: 36px;
      border: 1.5px solid #e2e8f0;
      border-radius: 9px;
      background: #f8fafc;
      color: #1e293b;
      font-size: 12.5px;
      font-weight: 600;
      padding: 0 10px;
      outline: none;
      transition: border-color 0.18s ease, background 0.18s ease, box-shadow 0.18s ease;
    }

    .st-control-input:hover {
      background: #ffffff;
      border-color: #cbd5e1;
    }

    .st-control-input:focus {
      background: #ffffff;
      border-color: #10b981;
      box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.14);
    }

    .st-btn-reset {
      height: 36px;
      padding: 0 12px;
      border-radius: 9px;
      border: 1.5px solid #e2e8f0;
      background: #ffffff;
      color: #475569;
      font-size: 12.5px;
      font-weight: 700;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      cursor: pointer;
      transition: all 0.18s ease;
    }

    .st-btn-reset:hover {
      background: #f8fafc;
      border-color: #cbd5e1;
      color: #0f172a;
      transform: translateY(-1px);
    }

    .st-btn-export {
      height: 36px;
      padding: 0 15px;
      border-radius: 9px;
      border: none;
      background: linear-gradient(135deg, #10b981 0%, #059669 100%);
      color: #ffffff;
      font-size: 12.5px;
      font-weight: 700;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      cursor: pointer;
      box-shadow: 0 4px 12px rgba(5, 150, 105, 0.25);
      transition: all 0.18s ease;
    }

    .st-btn-export:hover {
      transform: translateY(-1.5px);
      box-shadow: 0 8px 18px rgba(5, 150, 105, 0.34);
    }

    /* 4 Bento KPI Cards */
    .st-kpi-grid {
      display: grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      gap: 14px;
      margin-bottom: 18px;
    }

    .st-kpi-card {
      position: relative;
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      padding: 16px 18px;
      box-shadow: 0 4px 14px rgba(15, 23, 42, 0.03);
      overflow: hidden;
      transition: transform 0.22s cubic-bezier(0.22, 1, 0.36, 1),
                  box-shadow 0.22s cubic-bezier(0.22, 1, 0.36, 1),
                  border-color 0.22s ease;
    }

    .st-kpi-card::before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      height: 3.5px;
      background: linear-gradient(90deg, #10b981, #059669);
    }
    .st-kpi-card.is-blue::before { background: linear-gradient(90deg, #3b82f6, #1d4ed8); }
    .st-kpi-card.is-orange::before { background: linear-gradient(90deg, #f97316, #ea580c); }
    .st-kpi-card.is-slate::before { background: linear-gradient(90deg, #6366f1, #4f46e5); }

    .st-kpi-card:hover {
      transform: translateY(-4px);
      border-color: #cbd5e1;
      box-shadow: 0 14px 28px rgba(15, 23, 42, 0.08);
    }

    .st-kpi-top {
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 10px;
      margin-bottom: 10px;
    }

    .st-kpi-label {
      font-size: 11.5px;
      font-weight: 700;
      color: #64748b;
      text-transform: uppercase;
      letter-spacing: 0.03em;
      line-height: 1.35;
    }

    .st-kpi-icon {
      width: 38px;
      height: 38px;
      border-radius: 11px;
      display: grid;
      place-items: center;
      flex-shrink: 0;
      transition: transform 0.2s ease;
    }
    .st-kpi-card:hover .st-kpi-icon { transform: scale(1.07); }
    .st-kpi-icon.is-emerald { background: #ecfdf5; color: #059669; border: 1px solid #a7f3d0; }
    .st-kpi-icon.is-blue { background: #eff6ff; color: #2563eb; border: 1px solid #bfdbfe; }
    .st-kpi-icon.is-orange { background: #fff7ed; color: #ea580c; border: 1px solid #fed7aa; }
    .st-kpi-icon.is-indigo { background: #eef2ff; color: #4f46e5; border: 1px solid #c7d2fe; }

    .st-kpi-value {
      font-size: 1.55rem;
      font-weight: 800;
      color: #0f172a;
      line-height: 1.15;
      font-variant-numeric: tabular-nums;
      margin-bottom: 6px;
    }

    .st-kpi-sub {
      font-size: 12px;
      color: #64748b;
      display: flex;
      align-items: center;
      gap: 6px;
      flex-wrap: wrap;
    }

    .st-kpi-pill {
      display: inline-flex;
      align-items: center;
      padding: 2px 7px;
      border-radius: 999px;
      font-size: 11px;
      font-weight: 700;
      background: #ecfdf5;
      color: #059669;
    }
    .st-kpi-pill.is-blue { background: #eff6ff; color: #1d4ed8; }
    .st-kpi-pill.is-orange { background: #fff7ed; color: #c2410c; }
    .st-kpi-pill.is-red { background: #fef2f2; color: #dc2626; }

    /* Charts & Breakdown Grids */
    .st-charts-row {
      display: grid;
      grid-template-columns: minmax(0, 1.8fr) minmax(0, 1fr);
      gap: 16px;
      margin-bottom: 18px;
    }

    .st-details-row {
      display: grid;
      grid-template-columns: minmax(0, 1.3fr) minmax(0, 1fr);
      gap: 16px;
      align-items: start;
    }

    .st-panel {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      padding: 18px 20px;
      box-shadow: 0 4px 14px rgba(15, 23, 42, 0.03);
      transition: border-color 0.2s ease, box-shadow 0.2s ease;
    }

    .st-panel:hover {
      border-color: #cbd5e1;
      box-shadow: 0 10px 24px rgba(15, 23, 42, 0.05);
    }

    .st-panel-head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      margin-bottom: 14px;
      padding-bottom: 12px;
      border-bottom: 1px solid #f1f5f9;
    }

    .st-panel-title {
      margin: 0;
      font-size: 14.5px;
      font-weight: 800;
      color: #0f172a;
      display: inline-flex;
      align-items: center;
      gap: 8px;
    }

    .st-panel-title-icon {
      width: 28px;
      height: 28px;
      border-radius: 8px;
      background: #f1f5f9;
      color: #334155;
      display: grid;
      place-items: center;
      flex-shrink: 0;
    }

    .st-panel-sub {
      font-size: 12px;
      font-weight: 600;
      color: #64748b;
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      padding: 3px 9px;
      border-radius: 999px;
    }

    /* Bar Chart Canvas */
    .st-chart-canvas {
      min-height: 215px;
      display: flex;
      align-items: flex-end;
      gap: 10px;
      padding: 20px 8px 6px;
      overflow-x: auto;
      background-image: repeating-linear-gradient(
        to bottom,
        transparent 0,
        transparent 43px,
        rgba(226, 232, 240, 0.65) 43px,
        rgba(226, 232, 240, 0.65) 44px
      );
      border-bottom: 1px solid #cbd5e1;
    }

    .st-bar-col {
      flex: 1;
      min-width: 40px;
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 6px;
      cursor: default;
    }

    .st-bar-val {
      font-size: 10.5px;
      font-weight: 700;
      color: #059669;
      white-space: nowrap;
      font-variant-numeric: tabular-nums;
      transition: transform 0.18s ease, color 0.18s ease;
    }

    .st-bar-fill {
      width: 100%;
      max-width: 34px;
      background: linear-gradient(180deg, #34d399 0%, #059669 100%);
      border-radius: 8px 8px 2px 2px;
      box-shadow: 0 4px 10px rgba(16, 185, 129, 0.22);
      transform-origin: bottom;
      transition: transform 0.2s cubic-bezier(0.22, 1, 0.36, 1), filter 0.2s ease, box-shadow 0.2s ease;
    }

    .st-bar-col:hover .st-bar-fill {
      transform: scaleY(1.04);
      filter: brightness(1.06);
      box-shadow: 0 8px 18px rgba(16, 185, 129, 0.34);
    }

    .st-bar-col:hover .st-bar-val {
      transform: translateY(-2px);
      color: #047857;
    }

    .st-bar-date {
      font-size: 11px;
      color: #64748b;
      font-weight: 600;
      font-variant-numeric: tabular-nums;
    }

    /* Stacked Ratio Bar + Status Rows */
    .st-stacked-bar {
      display: flex;
      height: 10px;
      border-radius: 999px;
      overflow: hidden;
      background: #f1f5f9;
      margin-bottom: 14px;
      gap: 2px;
    }

    .st-status-row {
      padding: 7px 8px;
      border-radius: 10px;
      transition: background-color 0.16s ease;
      margin-bottom: 6px;
    }
    .st-status-row:hover {
      background: #f8fafc;
    }
    .st-status-meta {
      display: flex;
      justify-content: space-between;
      align-items: center;
      font-size: 12.5px;
      margin-bottom: 5px;
    }
    .st-status-name {
      display: inline-flex;
      align-items: center;
      gap: 7px;
      font-weight: 600;
      color: #334155;
    }
    .st-status-dot {
      width: 8px;
      height: 8px;
      border-radius: 50%;
      flex-shrink: 0;
    }
    .st-progress-track {
      height: 7px;
      background: #f1f5f9;
      border-radius: 999px;
      overflow: hidden;
    }

    /* Top Foods Table */
    .st-table {
      width: 100%;
      border-collapse: collapse;
      font-size: 13px;
    }
    .st-table th {
      padding: 10px 12px;
      background: #f8fafc;
      border-bottom: 1px solid #e2e8f0;
      font-size: 11px;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.04em;
      color: #64748b;
      text-align: left;
      white-space: nowrap;
    }
    .st-table td {
      padding: 11px 12px;
      border-bottom: 1px solid #f1f5f9;
      vertical-align: middle;
      font-variant-numeric: tabular-nums;
    }
    .st-table tbody tr {
      transition: background-color 0.16s ease;
    }
    .st-table tbody tr:hover {
      background: #f0fdf4;
    }

    .st-rank-badge {
      display: inline-grid;
      place-items: center;
      width: 26px;
      height: 26px;
      border-radius: 8px;
      font-size: 11.5px;
      font-weight: 800;
      background: #f1f5f9;
      color: #475569;
    }
    .st-rank-badge.rank-1 { background: #fef3c7; color: #b45309; border: 1px solid #fde68a; }
    .st-rank-badge.rank-2 { background: #e2e8f0; color: #334155; border: 1px solid #cbd5e1; }
    .st-rank-badge.rank-3 { background: #ffedd5; color: #c2410c; border: 1px solid #fed7aa; }

    /* Payment Cards & Top Customers */
    .st-pay-grid {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 10px;
    }
    .st-pay-card {
      border-radius: 12px;
      padding: 13px 14px;
      border: 1px solid #e2e8f0;
      background: #f8fafc;
      transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
    }
    .st-pay-card:hover {
      transform: translateY(-2px);
      box-shadow: 0 6px 16px rgba(15, 23, 42, 0.06);
      border-color: #cbd5e1;
    }
    .st-pay-card.is-bank {
      background: #f0fdf4;
      border-color: #bbf7d0;
    }
    .st-pay-card.is-bank:hover {
      border-color: #86efac;
      box-shadow: 0 6px 16px rgba(16, 185, 129, 0.12);
    }

    .st-cust-row {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      padding: 8px 10px;
      border-radius: 10px;
      transition: background-color 0.16s ease;
    }
    .st-cust-row:hover {
      background: #f8fafc;
    }
    .st-cust-left {
      display: flex;
      align-items: center;
      gap: 10px;
      min-width: 0;
    }
    .st-cust-avatar {
      width: 32px;
      height: 32px;
      border-radius: 50%;
      background: linear-gradient(135deg, #10b981, #059669);
      color: #ffffff;
      font-size: 12px;
      font-weight: 800;
      display: grid;
      place-items: center;
      flex-shrink: 0;
    }

    @media (max-width: 1180px) {
      .st-kpi-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
      }
      .st-charts-row,
      .st-details-row {
        grid-template-columns: 1fr;
      }
    }

    @media (max-width: 640px) {
      .st-section {
        padding: 16px;
      }
      .st-kpi-grid,
      .st-pay-grid {
        grid-template-columns: 1fr;
      }
      .st-toolbar {
        width: 100%;
      }
      .st-control-input {
        flex: 1 1 130px;
      }
    }

    /* --- MEMBERSHIP & LOYALTY SECTION (UI POLISH) --- */
    .membership-section .bs-header {
      margin-bottom: 18px;
      padding-bottom: 16px;
      border-bottom: 1px solid #f1f5f9;
    }

    .mem-kpi-grid {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 14px;
      margin-bottom: 20px;
    }

    .mem-kpi-card {
      background: linear-gradient(180deg, #ffffff 0%, #fffcf7 100%);
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      padding: 15px 18px;
      display: flex;
      align-items: center;
      gap: 14px;
      box-shadow: 0 4px 14px rgba(15, 23, 42, 0.03);
      transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
    }

    .mem-kpi-card:hover {
      transform: translateY(-2px);
      border-color: rgba(249, 115, 22, 0.35);
      box-shadow: 0 10px 24px rgba(249, 115, 22, 0.08);
    }

    .mem-kpi-icon {
      width: 44px;
      height: 44px;
      border-radius: 12px;
      display: grid;
      place-items: center;
      flex-shrink: 0;
    }

    .mem-kpi-icon.is-orange { background: #fff7ed; color: #ea580c; border: 1px solid #fed7aa; }
    .mem-kpi-icon.is-amber  { background: #fefce8; color: #d97706; border: 1px solid #fde68a; }
    .mem-kpi-icon.is-purple { background: #f5f3ff; color: #7c3aed; border: 1px solid #ddd6fe; }

    .mem-kpi-body { min-width: 0; }
    .mem-stat-label {
      display: block;
      color: #64748b;
      font-size: 11.5px;
      font-weight: 600;
      margin-bottom: 3px;
    }
    .mem-stat-val {
      display: block;
      color: #0f172a;
      font-size: 20px;
      font-weight: 800;
      line-height: 1.2;
      font-variant-numeric: tabular-nums;
    }
    .mem-kpi-card.is-highlight .mem-stat-val { color: #ea580c; }

    .membership-tab-bar {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      background: #f1f5f9;
      padding: 5px;
      border-radius: 12px;
      border: 1px solid #e2e8f0;
      margin: 0 0 18px;
    }

    .membership-tab-btn {
      border: 0;
      background: transparent;
      padding: 9px 16px;
      font-size: 13px;
      font-weight: 600;
      color: #64748b;
      cursor: pointer;
      border-radius: 9px;
      display: inline-flex;
      align-items: center;
      gap: 8px;
      transition: all .18s ease;
    }

    .membership-tab-btn:hover {
      color: #0f172a;
      background: rgba(255, 255, 255, 0.6);
    }

    .membership-tab-btn.active {
      color: #ea580c;
      font-weight: 700;
      background: #ffffff;
      box-shadow: 0 2px 8px rgba(15, 23, 42, 0.07);
    }

    .mem-controls-bar {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 12px;
      flex-wrap: wrap;
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 14px;
      padding: 12px 14px;
      box-shadow: 0 2px 10px rgba(15, 23, 42, 0.02);
    }

    .mem-search-box {
      display: flex;
      align-items: center;
      gap: 9px;
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 10px;
      padding: 0 13px;
      height: 40px;
      flex: 1 1 280px;
      max-width: 460px;
      color: #94a3b8;
      transition: border-color 0.18s ease, background 0.18s ease, box-shadow 0.18s ease;
    }

    .mem-search-box:focus-within {
      background: #ffffff;
      border-color: #fb923c;
      box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.12);
      color: #ea580c;
    }

    .mem-search-box input {
      border: 0;
      background: transparent;
      outline: 0;
      width: 100%;
      font-size: 13px;
      color: var(--ink);
    }

    .mem-filter-group {
      display: flex;
      align-items: center;
      gap: 10px;
      flex-wrap: wrap;
    }

    .mem-filter-group .filter-select {
      height: 40px;
      border-radius: 10px;
      border: 1px solid #e2e8f0;
      background-color: #f8fafc;
      padding: 0 32px 0 12px;
      font-size: 13px;
      font-weight: 600;
      color: #334155;
      min-width: 190px;
    }

    .mem-filter-group .secondary-button {
      height: 40px;
      border-radius: 10px;
      padding: 0 14px;
      display: inline-flex;
      align-items: center;
      gap: 7px;
      font-size: 13px;
      font-weight: 600;
      border: 1px solid #e2e8f0;
      background: #ffffff;
      color: #334155;
      transition: all 0.18s ease;
    }

    .mem-filter-group .secondary-button:hover {
      border-color: #fb923c;
      color: #ea580c;
      background: #fff7ed;
    }

    .membership-section .table-panel {
      border-radius: 16px;
      border: 1px solid #e2e8f0;
      box-shadow: 0 6px 20px rgba(15, 23, 42, 0.03);
      overflow: hidden;
    }

    .membership-table th {
      font-size: 11px;
      font-weight: 700;
      letter-spacing: 0.04em;
      color: #64748b;
      background: #f8fafc;
      padding: 13px 16px;
      white-space: nowrap;
    }

    .membership-table td {
      padding: 13px 16px;
      vertical-align: middle;
      font-variant-numeric: tabular-nums;
    }

    .membership-table tbody tr {
      transition: background-color 0.16s ease;
    }

    .membership-table tbody tr:hover {
      background: #fffaf5;
    }

    /* Tier Badges */
    .tier-badge {
      display: inline-flex;
      align-items: center;
      gap: 5px;
      padding: 4px 11px;
      border-radius: 999px;
      font-size: 11.5px;
      font-weight: 700;
      letter-spacing: .15px;
      white-space: nowrap;
    }

    .tier-badge-bronze { background: #fff7ed; border: 1px solid #fed7aa; color: #c2410c; }
    .tier-badge-silver { background: #f8fafc; border: 1px solid #cbd5e1; color: #475569; }
    .tier-badge-gold { background: #fef9c3; border: 1px solid #fde047; color: #a16207; }
    .tier-badge-diamond { background: #ecfeff; border: 1px solid #a5f3fc; color: #0e7490; }

    .mem-cell-user {
      display: flex;
      align-items: center;
      gap: 11px;
      min-width: 220px;
    }

    .mem-avatar {
      width: 38px;
      height: 38px;
      border-radius: 50%;
      background: linear-gradient(135deg, #fb923c, #ea580c);
      color: #fff;
      display: grid;
      place-items: center;
      font-size: 13px;
      font-weight: 800;
      flex-shrink: 0;
      box-shadow: 0 3px 10px rgba(234, 88, 12, 0.22);
    }

    .mem-details { min-width: 0; }
    .mem-details strong {
      display: block;
      font-size: 13px;
      font-weight: 700;
      color: #0f172a;
      line-height: 1.3;
    }
    .mem-details small {
      display: block;
      color: #64748b;
      font-size: 11.5px;
      margin-top: 2px;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
      max-width: 250px;
    }

    .membership-table .row-actions {
      display: inline-flex;
      align-items: center;
      gap: 8px;
    }

    .membership-table .action-button {
      border-radius: 9px;
      padding: 6px 11px;
      font-size: 12px;
      font-weight: 600;
      transition: all 0.16s ease;
    }

    .membership-table .action-button:hover {
      transform: translateY(-1px);
      box-shadow: 0 4px 10px rgba(15, 23, 42, 0.08);
    }

    @media (max-width: 900px) {
      .mem-kpi-grid {
        grid-template-columns: 1fr;
      }
      .membership-tab-bar {
        display: flex;
        width: 100%;
      }
      .membership-tab-btn {
        flex: 1;
        justify-content: center;
      }
    }

    /* Points Modal Dialog */
    .points-modal-dialog {
      width: min(780px, calc(100vw - 32px));
      max-height: min(90vh, 760px);
      padding: 0;
      border-radius: 16px;
      border: 0;
      box-shadow: 0 25px 80px rgba(0,0,0,.22);
    }

    .points-modal-body {
      padding: 16px 20px;
    }

    .mem-summary-strip {
      display: flex;
      align-items: center;
      gap: 14px;
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 12px;
      padding: 12px 16px;
      flex-wrap: wrap;
    }

    .mem-avatar-box {
      width: 42px;
      height: 42px;
      border-radius: 50%;
      background: linear-gradient(135deg, #fb923c, #ea580c);
      color: #fff;
      display: grid;
      place-items: center;
      font-size: 15px;
      font-weight: 800;
    }

    .mem-info-box strong { display: block; font-size: 13.5px; color: #0f172a; }
    .mem-info-box span { font-size: 11px; color: #64748b; }

    .mem-stat-pill-sm {
      background: #fff;
      border: 1px solid #e2e8f0;
      padding: 4px 10px;
      border-radius: 8px;
      font-size: 11px;
      display: inline-flex;
      align-items: center;
      gap: 5px;
    }

    .pts-positive { color: #16a34a; font-weight: 800; font-size: 12px; }
    .pts-negative { color: #dc2626; font-weight: 800; font-size: 12px; }

    .tx-type-tag {
      display: inline-block;
      padding: 2px 7px;
      border-radius: 6px;
      font-size: 9.5px;
      font-weight: 750;
    }
    .tx-type-earn { background: #dcfce7; color: #15803d; }
    .tx-type-redeem { background: #ffedd5; color: #c2410c; }
    .tx-type-voucher { background: #f3e8ff; color: #7e22ce; }
    .tx-type-restore { background: #e0f2fe; color: #0369a1; }
    .tx-type-revoke { background: #fee2e2; color: #b91c1c; }
    .tx-type-adjust { background: #f1f5f9; color: #475569; }

    .loyalty-alert-banner {
      padding: 10px 14px;
      border-radius: 10px;
      font-size: 12.5px;
      margin-bottom: 14px;
      display: flex;
      align-items: center;
      gap: 8px;
    }
    .loyalty-alert-banner.success { background: #dcfce7; color: #15803d; border: 1px solid #bbf7d0; }
    .loyalty-alert-banner.error { background: #fee2e2; color: #b91c1c; border: 1px solid #fecaca; }

    .loyalty-role-notice {
      background: #eff6ff;
      border: 1px solid #bfdbfe;
      border-radius: 10px;
      padding: 12px 16px;
      margin-bottom: 16px;
      display: flex;
      align-items: flex-start;
      gap: 12px;
      color: #1e40af;
      font-size: 12px;
    }
    .loyalty-role-notice strong { display: block; font-size: 13px; margin-bottom: 2px; }
    .loyalty-role-notice p { margin: 0; color: #3b82f6; }

    /* Member Edit / Tier Promotion Modal & Action Button */
    .action-button.edit-tier {
      background: #fff7ed;
      color: #c2410c;
      border: 1px solid #fed7aa;
    }
    .action-button.edit-tier:hover {
      background: #ea580c;
      color: #ffffff;
      border-color: #ea580c;
    }
    .tier-selector-grid {
      display: grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      gap: 10px;
      margin-top: 8px;
    }
    .tier-select-card {
      position: relative;
      border: 1.5px solid #e2e8f0;
      border-radius: 12px;
      padding: 12px 10px;
      background: #ffffff;
      cursor: pointer;
      text-align: center;
      transition: all .18s ease;
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 4px;
    }
    .tier-select-card:hover {
      border-color: #fdba74;
      background: #fffaf5;
      transform: translateY(-1px);
    }
    .tier-select-card.is-selected {
      border-color: #ea580c;
      background: #fff7ed;
      box-shadow: 0 0 0 3px rgba(234, 88, 12, 0.14);
    }
    .tier-select-card.tier-bronze.is-selected { border-color: #cd7f32; background: #fff7ed; }
    .tier-select-card.tier-silver.is-selected { border-color: #64748b; background: #f8fafc; box-shadow: 0 0 0 3px rgba(100, 116, 139, 0.14); }
    .tier-select-card.tier-gold.is-selected { border-color: #eab308; background: #fefce8; box-shadow: 0 0 0 3px rgba(234, 179, 8, 0.18); }
    .tier-select-card.tier-diamond.is-selected { border-color: #06b6d4; background: #ecfeff; box-shadow: 0 0 0 3px rgba(6, 182, 212, 0.16); }
    .tier-select-icon { font-size: 22px; line-height: 1; display: inline-flex; align-items: center; justify-content: center; }
    .vc-select-icon,
    .chat-badge-icon,
    .picker-header-icon,
    .ai-avatar-icon,
    .bubble-avatar,
    .vc-type-card .vc-type-icon,
    .mem-inline-icon { display: inline-flex; align-items: center; justify-content: center; }
    .vc-quick-tab,
    .bs-action-btn,
    .prompt-chip,
    .quick-reply-chip,
    .vc-btn-bday,
    .bn-btn-edit,
    .bn-btn-del,
    .bn-add-btn,
    .ft-save-btn,
    .banner-tab-btn,
    .tier-badge,
    .vc-scope-chip,
    .chat-assistant-status-pill,
    .ai-chip,
    .ai-action-btn,
    .ai-clear-btn,
    .btn-picker-trigger { display: inline-flex; align-items: center; gap: 6px; }
    .bn-card-schedule,
    .bn-card-link,
    .ft-preview-hotline,
    .ft-preview-meta { display: flex; align-items: center; gap: 6px; }
    .tier-select-name { font-size: 12.5px; font-weight: 800; color: #0f172a; }
    .tier-select-meta { font-size: 10px; color: #64748b; font-weight: 600; }
    .quick-pts-row {
      display: flex;
      gap: 6px;
      margin-top: 6px;
      flex-wrap: wrap;
    }
    .quick-pts-btn {
      background: #fff7ed;
      color: #c2410c;
      border: 1px solid #fed7aa;
      border-radius: 6px;
      padding: 3px 9px;
      font-size: 11px;
      font-weight: 750;
      cursor: pointer;
      transition: all .15s ease;
    }
    .quick-pts-btn:hover {
      background: #ea580c;
      color: #fff;
      border-color: #ea580c;
    }
    @media (max-width: 600px) {
      .tier-selector-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }

    /* === MODERN SOFT UI POLISH & BADGE VISIBILITY FIX === */
    [hidden],
    .nav-badge[hidden],
    .notif-badge[hidden] {
      display: none !important;
    }

    body {
      background: #f6f8fb !important;
      color: #1e293b;
      -webkit-font-smoothing: antialiased;
    }

    .sidebar {
      background: #ffffff !important;
      border-right: 1px solid #edf2f7 !important;
      box-shadow: 4px 0 24px rgba(15, 23, 42, 0.03) !important;
      padding: 18px 14px 12px !important;
      overflow: hidden !important;
    }

    .sidebar .brand {
      padding-bottom: 12px !important;
    }

    .sidebar .nav-list {
      display: flex !important;
      flex-direction: column;
      gap: 2px !important;
      flex: 1 1 auto;
      min-height: 0;
      overflow-y: auto;
      overflow-x: hidden;
      scrollbar-width: thin;
      scrollbar-color: rgba(148, 163, 184, 0.45) transparent;
      padding-right: 2px;
    }

    .sidebar .nav-list::-webkit-scrollbar {
      width: 5px;
    }
    .sidebar .nav-list::-webkit-scrollbar-thumb {
      background: rgba(148, 163, 184, 0.45);
      border-radius: 999px;
    }

    .nav-group-label {
      font-size: 10px;
      font-weight: 800;
      letter-spacing: 0.06em;
      text-transform: uppercase;
      color: #94a3b8;
      padding: 8px 10px 3px;
      margin: 4px 0 0;
      user-select: none;
    }

    .nav-group-label:first-child {
      margin-top: 0;
      padding-top: 2px;
    }

    .nav-item {
      border-radius: 10px !important;
      min-height: 36px !important;
      padding: 7px 11px !important;
      margin: 0 !important;
      gap: 10px !important;
      font-size: 13px !important;
      font-weight: 600 !important;
      color: #475569 !important;
      flex-shrink: 0;
      transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1) !important;
    }

    .nav-item svg {
      width: 17px !important;
      height: 17px !important;
    }

    .nav-item::before {
      top: 7px !important;
      bottom: 7px !important;
    }

    .sidebar-bottom {
      flex-shrink: 0;
      margin-top: 8px !important;
      padding-top: 8px;
      border-top: 1px solid #f1f5f9;
    }

    .sidebar-bottom .sidebar-link {
      margin: 0 !important;
      padding: 8px 11px !important;
      border-radius: 10px;
    }

    .nav-item:hover {
      background: #fff7ed !important;
      color: #ea580c !important;
      transform: translateX(2px);
    }

    .nav-item.active {
      background: linear-gradient(135deg, #fff7ed 0%, #ffedd5 100%) !important;
      color: #ea580c !important;
      font-weight: 700 !important;
      box-shadow: 0 2px 10px rgba(249, 115, 22, 0.1) !important;
    }

    .nav-badge {
      animation: none !important;
      box-shadow: 0 2px 6px rgba(239, 68, 68, 0.25) !important;
      font-size: 11px !important;
      min-width: 20px !important;
      height: 20px !important;
      line-height: 20px !important;
      padding: 0 6px !important;
    }

    .topbar {
      background: rgba(255, 255, 255, 0.9) !important;
      backdrop-filter: blur(12px);
      border-bottom: 1px solid #edf2f7 !important;
      box-shadow: 0 2px 12px rgba(15, 23, 42, 0.02) !important;
    }

    .table-panel,
    .stat-card,
    .chart-card,
    .bs-panel-card,
    .welcome-banner,
    .purpose-card,
    .bestseller-section > div[style*="background:#fff"] {
      border-radius: 16px !important;
      border-color: #edf2f7 !important;
      box-shadow: 0 4px 20px rgba(15, 23, 42, 0.035) !important;
    }

    .primary-button {
      border-radius: 10px !important;
      transition: all 0.2s ease !important;
      box-shadow: 0 4px 12px rgba(234, 88, 12, 0.18);
    }
    .primary-button:hover {
      transform: translateY(-1px);
      box-shadow: 0 6px 16px rgba(234, 88, 12, 0.25);
    }

    .secondary-button,
    .action-button {
      border-radius: 10px !important;
      transition: all 0.18s ease !important;
    }
    .secondary-button:hover,
    .action-button:hover {
      transform: translateY(-1px);
    }

    .bs-input,
    input[type="text"],
    input[type="number"],
    input[type="date"],
    input[type="datetime-local"],
    input[type="email"],
    select,
    textarea {
      border-radius: 10px !important;
      border: 1.5px solid #e2e8f0 !important;
      transition: border-color 0.18s ease, box-shadow 0.18s ease !important;
    }

    .bs-input:focus,
    input:focus,
    select:focus,
    textarea:focus {
      outline: none !important;
      border-color: #f97316 !important;
      box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.14) !important;
    }

    .top-search input,
    .top-search input:focus,
    .admin-chat-input-wrapper input,
    .admin-chat-input-wrapper input:focus,
    .chat-search-box input,
    .chat-search-box input:focus,
    .mem-search-box input,
    .mem-search-box input:focus {
      border: 0 !important;
      border-radius: 0 !important;
      background: transparent !important;
      box-shadow: none !important;
      outline: none !important;
    }

    table tbody tr {
      transition: background-color 0.15s ease;
    }
    table tbody tr:hover {
      background-color: #fafbfc;
    }

    dialog {
      border-radius: 18px !important;
      box-shadow: 0 24px 60px rgba(15, 23, 42, 0.18) !important;
    }

    /* === COMPREHENSIVE ADMIN UI POLISH & ANTI-OVERFLOW (UNPOLISHED SECTIONS ONLY) === */
    .main {
      min-width: 0;
      overflow-x: clip;
    }

    .topbar,
    .content {
      min-width: 0;
      max-width: 100%;
    }

    .page-heading {
      flex-wrap: wrap;
      gap: 14px 20px;
    }

    /* 1. Dashboard Overview: Stats, Purpose Card, Sales Analytics */
    #dashboard-stats .stat-card {
      padding: 20px 22px;
      border: 1px solid #e2e8f0;
      transition: transform .2s ease, box-shadow .2s ease, border-color .2s ease;
    }

    #dashboard-stats .stat-card:hover {
      transform: translateY(-2px);
      border-color: #fdba74;
      box-shadow: 0 12px 26px rgba(249, 115, 22, 0.1) !important;
    }

    #dashboard-stats .stat-value {
      font-variant-numeric: tabular-nums;
      letter-spacing: -0.5px;
    }

    #section-purpose.purpose-card {
      min-width: 0;
      max-width: 100%;
      flex-wrap: wrap;
      gap: 14px 20px;
      padding: 18px 22px;
      border: 1px solid #fed7aa !important;
      border-left: 4px solid #f97316 !important;
      background: linear-gradient(135deg, #ffffff 0%, #fffaf5 100%) !important;
      transition: transform .18s ease, box-shadow .18s ease;
    }

    #section-purpose.purpose-card:hover {
      transform: translateY(-1px);
      box-shadow: 0 10px 24px rgba(249, 115, 22, 0.08) !important;
    }

    #sales-analytics.analytics-grid {
      min-width: 0;
      max-width: 100%;
      gap: 20px;
    }

    #sales-analytics .analytics-card {
      min-width: 0;
      max-width: 100%;
      overflow: hidden;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      background: #ffffff;
      box-shadow: 0 4px 20px rgba(15, 23, 42, 0.035);
      transition: transform .2s ease, box-shadow .2s ease, border-color .2s ease;
    }

    #sales-analytics .analytics-card:hover {
      border-color: #fed7aa;
      box-shadow: 0 12px 28px rgba(15, 23, 42, 0.06);
    }

    #sales-analytics .analytics-heading {
      display: flex;
      flex-wrap: wrap;
      align-items: flex-start;
      justify-content: space-between;
      gap: 12px 16px;
    }

    #sales-analytics .analytics-heading-main,
    #sales-analytics .analytics-heading-controls {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 10px;
      min-width: 0;
      max-width: 100%;
    }

    #sales-analytics .chart-summary {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
      gap: 10px;
      width: 100%;
      margin-top: 6px;
    }

    #sales-analytics .chart-summary-item {
      min-width: 0;
      padding: 10px 12px;
      border-radius: 12px;
      background: #f8fafc;
      border: 1px solid #edf2f7;
    }

    #sales-analytics .legend-name {
      min-width: 0;
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
    }

    @media (max-width: 1180px) {
      #sales-analytics.analytics-grid {
        grid-template-columns: minmax(0, 1fr) !important;
      }
    }

    /* 2. Shared CRUD Table Panels (Dashboard, Categories, Products, Restaurants, Orders, Users) */
    .content > .table-panel {
      min-width: 0;
      max-width: 100%;
      overflow: hidden;
      border: 1px solid #e2e8f0 !important;
      background: #ffffff;
    }

    .content > .table-panel .panel-heading {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 14px 20px;
      padding: 20px 24px 16px;
      border-bottom: 1px solid #f1f5f9;
    }

    .content > .table-panel .panel-heading h2 {
      font-size: 17px;
      font-weight: 800;
      color: #0f172a;
      margin: 0;
    }

    .content > .table-panel .panel-heading p {
      font-size: 12.5px;
      color: #64748b;
      margin: 4px 0 0;
    }

    .content > .table-panel .panel-filters {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 10px;
      width: auto;
      max-width: 100%;
    }

    .content > .table-panel .filter-select {
      min-width: 170px;
      max-width: 100%;
      height: 38px;
      padding: 0 12px;
      font-size: 13px;
      font-weight: 600;
      color: #334155;
      background: #f8fafc;
    }

    .content > .table-panel {
      min-width: 0;
      max-width: 100%;
      overflow: hidden;
    }

    .content > .table-panel .table-wrap {
      width: 100%;
      max-width: 100%;
      overflow-x: auto;
      -webkit-overflow-scrolling: touch;
      scrollbar-width: thin;
    }

    .content > .table-panel table {
      width: 100%;
      border-collapse: collapse;
    }

    .content > .table-panel thead th {
      background: #f8fafc;
      color: #475569;
      font-size: 11.5px;
      font-weight: 800;
      letter-spacing: 0.04em;
      text-transform: uppercase;
      padding: 12px 12px;
      border-bottom: 1px solid #e2e8f0;
      white-space: nowrap;
    }

    .content > .table-panel tbody td {
      padding: 11px 12px;
      font-size: 13px;
      color: #1e293b;
      border-bottom: 1px solid #f1f5f9;
      vertical-align: middle;
      white-space: normal;
      overflow-wrap: break-word;
    }

    .content > .table-panel .row-actions {
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 6px;
      flex-wrap: nowrap;
      white-space: nowrap;
    }

    .order-status-picker {
      display: inline-flex;
      position: relative;
    }

    .order-status-trigger {
      display: inline-flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      min-width: 144px;
      height: 36px;
      padding: 0 11px 0 13px;
      border: 1px solid transparent;
      border-radius: 11px;
      font-family: inherit;
      font-size: 12px;
      font-weight: 700;
      line-height: 1;
      cursor: pointer;
      transition: background .16s ease, border-color .16s ease, box-shadow .16s ease, transform .16s ease;
    }

    .order-status-trigger:hover {
      transform: translateY(-1px);
      box-shadow: 0 5px 12px rgba(15, 23, 42, .1);
    }

    .order-status-trigger:focus-visible,
    .order-status-option:focus-visible {
      outline: 3px solid rgba(59, 130, 246, .28);
      outline-offset: 2px;
    }

    .order-status-trigger:disabled {
      opacity: .65;
      cursor: wait;
      transform: none;
    }

    .order-status-locked {
      cursor: not-allowed;
      opacity: .9;
    }

    .order-status-locked:hover {
      transform: none;
      box-shadow: none;
    }

    .order-status-trigger-chevron {
      width: 14px;
      height: 14px;
      flex: 0 0 auto;
      transition: transform .18s ease;
    }

    .order-status-picker.is-open .order-status-trigger-chevron {
      transform: rotate(180deg);
    }

    .order-status-trigger.is-pending,
    .order-status-option.is-pending {
      background: #fff3cf;
      color: #8a5a00;
      border-color: #f1d27b;
    }

    .order-status-trigger.is-preparing,
    .order-status-option.is-preparing {
      background: #f1e7fb;
      color: #69438d;
      border-color: #ddc5f2;
    }

    .order-status-trigger.is-delivering,
    .order-status-option.is-delivering {
      background: #e0f0fc;
      color: #245b86;
      border-color: #b7d9f3;
    }

    .order-status-trigger.is-completed,
    .order-status-option.is-completed {
      background: #2563c7;
      color: #ffffff;
      border-color: #1d55ad;
    }

    .order-status-trigger.is-cancelled,
    .order-status-option.is-cancelled {
      background: #fde3e3;
      color: #963f46;
      border-color: #f2c3c6;
    }

    .order-status-menu {
      position: fixed;
      z-index: 2500;
      display: grid;
      gap: 5px;
      min-width: 176px;
      max-height: min(320px, calc(100vh - 16px));
      overflow-y: auto;
      padding: 6px;
      border: 1px solid #e2e8f0;
      border-radius: 14px;
      background: #ffffff;
      box-shadow: 0 16px 36px rgba(15, 23, 42, .18), 0 3px 8px rgba(15, 23, 42, .08);
      animation: order-status-menu-in .14s ease-out;
    }

    .order-status-menu[hidden] {
      display: none;
    }

    @keyframes order-status-menu-in {
      from { opacity: 0; transform: translateY(-4px) scale(.98); }
      to { opacity: 1; transform: translateY(0) scale(1); }
    }

    .order-status-option {
      display: flex;
      align-items: center;
      gap: 9px;
      width: 100%;
      min-height: 36px;
      padding: 7px 9px;
      border: 1px solid transparent;
      border-radius: 9px;
      font-family: inherit;
      font-size: 12px;
      font-weight: 600;
      line-height: 1.3;
      text-align: left;
      cursor: pointer;
      transition: filter .14s ease, transform .14s ease;
    }

    .order-status-option:hover {
      filter: saturate(1.12) brightness(.98);
      transform: translateX(2px);
    }

    .order-status-option:disabled,
    .order-status-option.is-disabled {
      opacity: .38;
      cursor: not-allowed;
      pointer-events: none;
      filter: grayscale(.35);
      transform: none;
    }

    .order-status-option-dot {
      width: 8px;
      height: 8px;
      flex: 0 0 auto;
      border-radius: 50%;
      background: currentColor;
      opacity: .65;
    }

    .order-status-option.is-completed .order-status-option-dot {
      background: #ffffff;
      opacity: .9;
    }

    .order-status-option-check {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 15px;
      height: 15px;
      margin-left: auto;
    }

    .status-select-proxy {
      display: none;
    }

    .table-filter-toolbar {
      display: flex;
      flex-wrap: wrap;
      align-items: flex-end;
      gap: 10px 12px;
      padding: 12px 14px;
      margin: 0 0 14px;
      border-radius: 14px;
      border: 1px solid #e2e8f0;
      background: #f8fafc;
      max-width: 100%;
      box-sizing: border-box;
    }

    .table-filter-field {
      display: flex;
      flex-direction: column;
      gap: 5px;
      min-width: 0;
    }

    .table-filter-field.is-search {
      flex: 1 1 220px;
    }

    .table-filter-field label {
      font-size: 12px;
      font-weight: 700;
      color: #475569;
    }

    .table-filter-field .bs-input {
      height: 36px;
      padding: 0 11px;
      border-radius: 10px;
      border: 1px solid #cbd5e1;
      background: #ffffff;
      font-size: 13px;
      color: #0f172a;
    }

    .table-date-range-group {
      display: flex;
      align-items: flex-end;
      gap: 8px;
      flex-wrap: wrap;
    }

    .table-date-arrow {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      height: 36px;
      color: #ea580c;
      font-weight: 800;
      padding: 0 2px;
      user-select: none;
    }

    .table-date-box {
      position: relative;
      display: flex;
      align-items: center;
      width: 142px;
    }

    .table-date-box .bs-input {
      width: 100%;
      padding-right: 32px;
      font-variant-numeric: tabular-nums;
    }

    .table-date-picker-btn {
      position: absolute;
      right: 5px;
      top: 50%;
      transform: translateY(-50%);
      width: 26px;
      height: 26px;
      border: none;
      background: transparent;
      color: #64748b;
      border-radius: 6px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      padding: 0;
    }

    .table-date-picker-btn:hover {
      background: #f1f5f9;
      color: #ea580c;
    }

    .table-date-native {
      position: absolute;
      right: 5px;
      bottom: 0;
      width: 26px;
      height: 26px;
      opacity: 0;
      pointer-events: none;
    }

    .content > .table-panel tbody tr {
      transition: background-color .16s ease;
    }

    .content > .table-panel tbody tr:hover {
      background-color: #fffaf5 !important;
    }

    .product-name-cell {
      display: flex;
      align-items: center;
      gap: 11px;
      min-width: 180px;
      max-width: 290px;
    }

    .product-thumb-link {
      flex-shrink: 0;
      display: inline-block;
      border-radius: 10px;
      overflow: hidden;
      border: 1px solid #e2e8f0;
      background: #f8fafc;
      line-height: 0;
      transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease;
    }

    .product-thumb-link:hover {
      transform: scale(1.06);
      border-color: #f97316;
      box-shadow: 0 4px 12px rgba(249, 115, 22, 0.22);
    }

    .product-thumb-link img,
    .cat-thumb-img {
      width: 44px;
      height: 44px;
      object-fit: cover;
      display: block;
      border-radius: 10px;
      flex-shrink: 0;
    }

    .cat-thumb-img {
      border: 1px solid #fed7aa;
      background: #fff7ed;
    }

    .product-thumb-placeholder,
    .user-avatar-chip {
      width: 40px;
      height: 40px;
      border-radius: 10px;
      display: inline-grid;
      place-items: center;
      flex-shrink: 0;
      background: linear-gradient(135deg, #fff7ed 0%, #ffedd5 100%);
      color: #ea580c;
      border: 1px solid #fed7aa;
      font-weight: 800;
      font-size: 15px;
    }

    .user-avatar-chip {
      border-radius: 999px;
    }

    .cell-stack {
      display: flex;
      flex-direction: column;
      gap: 2px;
      min-width: 0;
    }

    .cell-title {
      font-weight: 700;
      color: #0f172a;
      line-height: 1.38;
    }

    .cell-strong {
      font-weight: 600;
      color: #334155;
    }

    .cell-title-clamp,
    .cell-clamp {
      display: -webkit-box;
      -webkit-line-clamp: 2;
      -webkit-box-orient: vertical;
      overflow: hidden;
      max-width: 240px;
      line-height: 1.4;
    }

    .cell-sub {
      display: block;
      font-size: 11.5px;
      color: #64748b;
      margin-top: 2px;
    }

    .cell-money {
      font-weight: 800;
      color: #ea580c;
      white-space: nowrap;
      font-variant-numeric: tabular-nums;
    }

    .cell-date {
      white-space: nowrap;
      font-size: 12.5px;
      color: #475569;
      font-variant-numeric: tabular-nums;
    }

    .cell-link {
      color: #2563eb;
      text-decoration: none;
      font-weight: 600;
    }

    .cell-link:hover {
      text-decoration: underline;
    }

    .category-chip,
    .count-chip,
    .role-chip,
    .order-code-chip,
    .topping-pill {
      display: inline-flex;
      align-items: center;
      gap: 4px;
      padding: 4px 10px;
      border-radius: 999px;
      font-size: 11.5px;
      font-weight: 700;
      white-space: nowrap;
    }

    .category-chip {
      background: #f1f5f9;
      color: #334155;
      border: 1px solid #e2e8f0;
    }

    .count-chip {
      background: #eff6ff;
      color: #1d4ed8;
      border: 1px solid #bfdbfe;
    }

    .role-chip {
      background: #f8fafc;
      color: #475569;
      border: 1px solid #e2e8f0;
    }

    .order-code-chip {
      background: #fff7ed;
      color: #c2410c;
      border: 1px solid #fed7aa;
      font-weight: 800;
    }

    .topping-pill {
      background: #fff7ed;
      color: #ea580c;
      border: 1px solid #fed7aa;
    }

    .topping-pill.is-empty {
      background: #f8fafc;
      color: #94a3b8;
      border-color: #e2e8f0;
    }

    .content > .table-panel .status-badge {
      white-space: nowrap;
      font-size: 11.5px;
      font-weight: 750;
      padding: 4px 10px;
      border-radius: 999px;
    }

    .content > .table-panel thead th:last-child,
    .content > .table-panel tbody td:last-child {
      text-align: center;
    }

    .content > .table-panel .row-actions {
      display: flex;
      align-items: center;
      justify-content: center;
      width: 100%;
      gap: 6px;
      white-space: nowrap;
    }

    .content > .table-panel .action-button {
      padding: 6px 11px;
      font-size: 12px;
      font-weight: 700;
      border: 1px solid #e2e8f0;
      background: #ffffff;
      color: #334155;
    }

    .content > .table-panel .action-button:hover {
      background: #fff7ed;
      border-color: #fdba74;
      color: #ea580c;
      box-shadow: 0 3px 10px rgba(249, 115, 22, 0.14);
    }

    .content > .table-panel .action-button.delete {
      color: #dc2626;
      border-color: #fecaca;
      background: #fff5f5;
    }

    .content > .table-panel .action-button.delete:hover {
      background: #dc2626;
      border-color: #dc2626;
      color: #ffffff;
    }

    .content > .table-panel .order-shipper-select {
      max-width: 150px;
      min-height: 31px;
      padding: 5px 25px 5px 8px;
      border: 1px solid #fed7aa;
      border-radius: 8px;
      background: #fffaf5;
      color: #9a3412;
      font: inherit;
      font-size: 11px;
      font-weight: 700;
      cursor: pointer;
    }

    .content > .table-panel .table-footer {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 12px 16px;
      padding: 14px 22px;
      background: #fafbfc;
      border-top: 1px solid #f1f5f9;
    }

    /* 3. Customer Messages Inbox (#chat-inbox) */
    #chat-inbox.chat-inbox {
      min-width: 0;
      max-width: 100%;
    }

    #chat-inbox .chat-inbox-panel {
      min-width: 0;
      max-width: 100%;
      border-radius: 16px;
      border: 1px solid #e2e8f0;
      box-shadow: 0 4px 20px rgba(15, 23, 42, 0.04);
    }

    #chat-inbox .chat-thread-heading {
      flex-wrap: wrap;
      gap: 10px 14px;
    }

    #chat-inbox .chat-customer-profile {
      min-width: 0;
      flex: 1 1 220px;
    }

    #chat-inbox .admin-chat-messages {
      min-width: 0;
    }

    #chat-inbox .admin-chat-message {
      min-width: 0;
      max-width: min(86%, 620px);
      overflow-wrap: anywhere;
      word-break: break-word;
    }

    #chat-inbox .admin-chat-message:hover {
      transform: translateY(-1px);
      box-shadow: 0 6px 14px rgba(15, 23, 42, 0.06);
    }

    #chat-inbox .ai-quick-chips {
      display: flex;
      flex-wrap: wrap;
      gap: 6px;
      max-width: 100%;
    }

    #chat-inbox .admin-chat-form {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 10px;
      min-width: 0;
    }

    #chat-inbox .admin-chat-input-wrapper {
      min-width: 0;
      flex: 1 1 220px;
    }

    @media (max-width: 1080px) {
      #chat-inbox.chat-inbox {
        grid-template-columns: minmax(0, 1fr) !important;
        height: auto !important;
      }

      #chat-inbox .chat-inbox-panel {
        min-height: 360px;
        max-height: 620px;
      }
    }

    /* 4. AI Chatbot Console (#ai-bot-section) */
    #ai-bot-section.ai-bot-panel {
      min-width: 0;
      max-width: 100%;
    }

    #ai-bot-section .ai-bot-container {
      min-width: 0;
      max-width: 100%;
      overflow: hidden;
      border-radius: 18px;
      border: 1px solid #e2e8f0;
      box-shadow: 0 6px 24px rgba(15, 23, 42, 0.045);
    }

    #ai-bot-section .ai-bot-header {
      flex-wrap: wrap;
      gap: 12px 16px;
    }

    #ai-bot-section .ai-bot-header-left {
      min-width: 0;
      flex: 1 1 260px;
    }

    #ai-bot-section .ai-bot-chat-window {
      min-width: 0;
    }

    #ai-bot-section .ai-chat-bubble {
      max-width: min(88%, 740px);
      min-width: 0;
      overflow-wrap: anywhere;
      word-break: break-word;
      transition: transform .16s ease, box-shadow .16s ease;
    }

    #ai-bot-section .ai-chat-bubble:hover {
      box-shadow: 0 6px 16px rgba(15, 23, 42, 0.06);
    }

    #ai-bot-section .ai-bot-input-form {
      display: flex;
      flex-wrap: wrap;
      gap: 10px;
      min-width: 0;
    }

    #ai-bot-section .ai-bot-input-form input {
      min-width: 0;
      flex: 1 1 220px;
    }

    /* 5. Customer Reviews (#reviews-section) */
    #reviews-section.reviews-panel {
      min-width: 0;
      max-width: 100%;
      padding: 24px;
      border: 1px solid #e2e8f0;
      border-radius: 18px;
      background: #ffffff;
      box-shadow: 0 4px 20px rgba(15, 23, 42, 0.035);
    }

    #reviews-section .reviews-panel-heading {
      display: flex;
      flex-wrap: wrap;
      align-items: flex-end;
      justify-content: space-between;
      gap: 14px 20px;
      margin-bottom: 18px;
      padding-bottom: 16px;
      border-bottom: 1px solid #f1f5f9;
    }

    #reviews-section .reviews-controls {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 10px;
      min-width: 0;
      max-width: 100%;
    }

    #reviews-section .reviews-filter-select {
      max-width: 100%;
      min-width: 150px;
    }

    #reviews-section .reviews-filter-toolbar {
      display: flex;
      flex-wrap: wrap;
      align-items: flex-end;
      gap: 12px;
      padding: 14px 16px;
      margin-bottom: 16px;
      border-radius: 14px;
      border: 1px solid #e2e8f0;
      background: #f8fafc;
    }

    #reviews-section .reviews-filter-field {
      display: flex;
      flex-direction: column;
      gap: 5px;
      min-width: 0;
    }

    #reviews-section .reviews-filter-field.is-search {
      flex: 1 1 240px;
    }

    #reviews-section .reviews-filter-field label {
      font-size: 12px;
      font-weight: 700;
      color: #475569;
    }

    #reviews-section .reviews-filter-field .bs-input {
      height: 38px;
      padding: 0 12px;
      border-radius: 10px;
      border: 1px solid #cbd5e1;
      background: #ffffff;
      font-size: 13.5px;
      color: #0f172a;
    }

    #reviews-section .reviews-filter-actions {
      display: flex;
      align-items: center;
      gap: 8px;
      margin-left: auto;
    }

    #reviews-section .reviews-date-range-group {
      display: flex;
      align-items: flex-end;
      gap: 8px;
      flex-wrap: wrap;
    }

    #reviews-section .reviews-date-arrow {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      height: 38px;
      color: #ea580c;
      font-weight: 800;
      padding: 0 2px;
      user-select: none;
    }

    #reviews-section .reviews-date-box {
      position: relative;
      display: flex;
      align-items: center;
      width: 148px;
    }

    #reviews-section .reviews-date-box .bs-input {
      width: 100%;
      padding-right: 34px;
      font-variant-numeric: tabular-nums;
    }

    #reviews-section .reviews-date-picker-btn {
      position: absolute;
      right: 6px;
      top: 50%;
      transform: translateY(-50%);
      width: 26px;
      height: 26px;
      border: none;
      background: transparent;
      color: #64748b;
      border-radius: 6px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      padding: 0;
    }

    #reviews-section .reviews-date-picker-btn:hover {
      background: #f1f5f9;
      color: #ea580c;
    }

    #reviews-section .reviews-date-native {
      position: absolute;
      right: 6px;
      bottom: 0;
      width: 26px;
      height: 26px;
      opacity: 0;
      pointer-events: none;
    }

    #reviews-section .reviews-list {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(min(100%, 360px), 1fr));
      gap: 16px;
      min-width: 0;
    }

    #reviews-section .review-card {
      min-width: 0;
      max-width: 100%;
      overflow: hidden;
      padding: 18px 20px;
      border-radius: 15px;
      border: 1px solid #e2e8f0;
      background: #ffffff;
      transition: transform .2s ease, box-shadow .2s ease, border-color .2s ease;
    }

    #reviews-section .review-card:hover {
      transform: translateY(-2px);
      border-color: #fdba74;
      box-shadow: 0 12px 26px rgba(249, 115, 22, 0.09);
    }

    #reviews-section .review-card-top {
      display: flex;
      flex-wrap: wrap;
      align-items: flex-start;
      justify-content: space-between;
      gap: 8px 12px;
      min-width: 0;
    }

    #reviews-section .review-customer {
      min-width: 0;
      flex: 1 1 160px;
    }

    #reviews-section .review-target {
      display: inline-block;
      max-width: 100%;
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
      vertical-align: middle;
    }

    #reviews-section .review-comment {
      font-size: 13.5px;
      line-height: 1.58;
      color: #334155;
      overflow-wrap: anywhere;
    }

    #reviews-section .reviews-view-toggle {
      display: inline-flex;
      align-items: center;
      background: #f1f5f9;
      padding: 3px;
      border-radius: 10px;
      border: 1px solid #e2e8f0;
      gap: 2px;
    }

    #reviews-section .reviews-view-btn {
      display: inline-flex;
      align-items: center;
      gap: 5px;
      padding: 5px 10px;
      border: none;
      border-radius: 8px;
      background: transparent;
      color: #64748b;
      font-size: 12.5px;
      font-weight: 600;
      cursor: pointer;
      transition: background .18s ease, color .18s ease, box-shadow .18s ease;
    }

    #reviews-section .reviews-view-btn.active {
      background: #ffffff;
      color: #ea580c;
      box-shadow: 0 1px 4px rgba(15, 23, 42, 0.08);
    }

    #reviews-section .reviews-list.view-list {
      display: flex;
      flex-direction: column;
      gap: 10px;
    }

    #reviews-section .reviews-list.view-list .review-card {
      display: grid;
      grid-template-columns: minmax(170px, 210px) 1fr auto;
      grid-template-areas:
        "top stars meta"
        "top comment meta"
        "top reply meta";
      align-items: start;
      gap: 4px 18px;
      padding: 14px 18px;
      border-radius: 12px;
    }

    #reviews-section .reviews-list.view-list .review-card:hover {
      transform: none;
      box-shadow: 0 6px 18px rgba(249, 115, 22, 0.08);
    }

    #reviews-section .reviews-list.view-list .review-card-top {
      grid-area: top;
      flex-direction: column;
      align-items: flex-start;
      gap: 6px;
    }

    #reviews-section .reviews-list.view-list .review-customer {
      flex: none;
      width: 100%;
    }

    #reviews-section .reviews-list.view-list .review-stars {
      grid-area: stars;
      margin: 0;
    }

    #reviews-section .reviews-list.view-list .review-comment {
      grid-area: comment;
      margin: 2px 0 0;
    }

    #reviews-section .reviews-list.view-list .review-card > div[style*="border-left:3px solid #ea580c"] {
      grid-area: reply;
      margin: 6px 0 0 !important;
    }

    #reviews-section .reviews-list.view-list .review-card-meta {
      grid-area: meta;
      flex-direction: column;
      align-items: flex-end !important;
      justify-content: center;
      gap: 8px !important;
      margin: 0;
      padding: 0;
      border-top: none;
      min-width: 165px;
    }

    @media (max-width: 900px) {
      #reviews-section .reviews-list.view-list .review-card {
        display: flex;
        flex-direction: column;
        gap: 8px;
      }
      #reviews-section .reviews-list.view-list .review-card-meta {
        width: 100%;
        flex-direction: row;
        align-items: center !important;
        justify-content: space-between;
        padding-top: 8px;
        border-top: 1px solid #f1f5f9;
      }
    }

    /* 6. Banners Management (#banners-section / .bn-*) */
    .bn-section {
      min-width: 0;
      max-width: 100%;
    }

    .bn-section .bs-header {
      flex-wrap: wrap;
      gap: 14px 20px;
    }

    .bn-header-actions {
      flex-shrink: 0;
    }

    .bn-add-btn {
      display: inline-flex;
      align-items: center;
      gap: 8px;
    }

    .bn-interval-card {
      margin-bottom: 1.25rem;
      padding: 1.15rem 1.35rem;
      background: linear-gradient(135deg, #fffaf5 0%, #fff7ed 100%);
      border: 1.5px solid #fed7aa !important;
      transition: border-color .2s ease, box-shadow .2s ease;
    }

    .bn-interval-card:hover {
      border-color: #fb923c !important;
      box-shadow: 0 10px 24px rgba(249, 115, 22, 0.09) !important;
    }

    .bn-interval-row {
      display: flex;
      align-items: center;
      justify-content: space-between;
      flex-wrap: wrap;
      gap: 14px;
    }

    .bn-interval-title {
      font-weight: 800;
      color: #9a3412;
      margin: 0 0 3px;
      font-size: 15px;
    }

    .bn-interval-sub {
      font-size: 12.5px;
      color: #7c2d12;
      margin: 0;
    }

    .bn-interval-controls {
      display: flex;
      align-items: center;
      flex-wrap: wrap;
      gap: 8px;
    }

    .bn-interval-input {
      width: 96px !important;
      font-weight: 800;
      text-align: center;
    }

    .bn-interval-unit {
      font-weight: 700;
      color: #9a3412;
      font-size: 13.5px;
    }

    .bn-preset-group {
      display: flex;
      flex-wrap: wrap;
      gap: 6px;
      margin-left: 4px;
    }

    .banner-interval-preset {
      padding: 6px 11px !important;
      font-size: 12px !important;
      font-weight: 700 !important;
    }

    .bn-tabs-bar {
      display: flex;
      flex-wrap: wrap;
      gap: 10px;
      margin-bottom: 1rem;
    }

    .banner-tab-btn.primary-button {
      background: linear-gradient(135deg, #f97316, #ea580c) !important;
      border-color: #ea580c !important;
      color: #ffffff !important;
    }

    .bn-toolbar {
      display: grid;
      grid-template-columns: minmax(210px, 1.8fr) repeat(3, minmax(150px, 1fr)) auto;
      gap: 12px;
      align-items: end;
      margin-bottom: 1rem;
      padding: 14px 16px;
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 14px;
      box-shadow: 0 3px 14px rgba(15, 23, 42, 0.03);
    }

    .bn-field {
      min-width: 0;
      display: flex;
      flex-direction: column;
      gap: 4px;
    }

    .bn-field label {
      font-size: 11px;
      font-weight: 750;
      color: #64748b;
      text-transform: uppercase;
      letter-spacing: 0.03em;
    }

    .bn-field .bs-input {
      width: 100%;
      min-width: 0;
      height: 38px;
      font-size: 13px;
    }

    .bn-toolbar-end {
      display: flex;
      align-items: center;
      gap: 10px;
      flex-wrap: wrap;
    }

    .bn-reset-btn {
      padding: 0 13px !important;
      height: 38px;
      font-size: 12.5px !important;
      font-weight: 700 !important;
    }

    .bn-filter-count {
      font-size: 12.5px;
      color: #64748b;
      font-weight: 700;
      white-space: nowrap;
    }

    .bn-table-card {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      overflow: hidden;
      box-shadow: 0 4px 20px rgba(15, 23, 42, 0.035);
    }

    .bn-table-wrap {
      width: 100%;
      overflow-x: auto;
      -webkit-overflow-scrolling: touch;
    }

    .bn-table {
      width: 100%;
      border-collapse: collapse;
      text-align: left;
    }

    .bn-table thead tr {
      background: #f8fafc;
      border-bottom: 1px solid #e2e8f0;
      font-size: 11.5px;
      color: #475569;
      text-transform: uppercase;
      letter-spacing: 0.04em;
    }

    .bn-table th {
      padding: 13px 16px;
      white-space: nowrap;
    }

    .bn-row {
      border-bottom: 1px solid #f1f5f9;
      transition: background-color .16s ease;
    }

    .bn-row:hover {
      background-color: #fffaf5;
    }

    .bn-row td {
      padding: 13px 16px;
      vertical-align: middle;
    }

    .bn-cell-order {
      font-weight: 800;
      color: #334155;
      white-space: nowrap;
    }

    .bn-thumb {
      width: 104px;
      height: 58px;
      object-fit: cover;
      border-radius: 10px;
      border: 1px solid #e2e8f0;
      display: block;
      transition: transform .18s ease, box-shadow .18s ease;
    }

    .bn-thumb:hover {
      transform: scale(1.04);
      box-shadow: 0 4px 12px rgba(15, 23, 42, 0.12);
    }

    .bn-cell-title {
      font-weight: 750;
      color: #0f172a;
      margin-bottom: 3px;
      font-size: 13.5px;
    }

    .bn-cell-sub {
      font-size: 12px;
      color: #64748b;
      margin-bottom: 4px;
      display: -webkit-box;
      -webkit-line-clamp: 2;
      -webkit-box-orient: vertical;
      overflow: hidden;
      max-width: 280px;
    }

    .bn-cell-badge {
      display: inline-block;
      background: #fff7ed;
      color: #ea580c;
      border: 1px solid #fed7aa;
      font-size: 11px;
      font-weight: 750;
      padding: 2px 8px;
      border-radius: 6px;
    }

    .bn-cell-schedule {
      font-size: 12px;
      color: #475569;
      white-space: nowrap;
      line-height: 1.5;
    }

    .bn-status-pill {
      display: inline-flex;
      align-items: center;
      font-size: 12px;
      font-weight: 750;
      padding: 4px 11px;
      border-radius: 999px;
      white-space: nowrap;
    }

    .bn-cell-actions {
      text-align: center;
      white-space: nowrap;
    }

    .bn-action-group {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 6px;
      flex-wrap: nowrap;
    }

    .bn-btn-toggle,
    .bn-btn-edit,
    .bn-btn-del {
      padding: 6px 11px !important;
      font-size: 12px !important;
      font-weight: 700 !important;
    }

    .bn-btn-edit {
      background: #eff6ff !important;
      color: #2563eb !important;
      border-color: #bfdbfe !important;
    }

    .bn-btn-edit:hover {
      background: #2563eb !important;
      color: #ffffff !important;
    }

    .bn-btn-del {
      background: #fef2f2 !important;
      color: #dc2626 !important;
      border-color: #fecaca !important;
    }

    .bn-btn-del:hover {
      background: #dc2626 !important;
      color: #ffffff !important;
    }

    .bn-empty-cell {
      text-align: center;
      padding: 2.5rem;
      color: #64748b;
    }

    .bn-empty-grid {
      grid-column: 1 / -1;
      text-align: center;
      padding: 3rem;
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 14px;
      color: #64748b;
    }

    .bn-cards-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(min(100%, 320px), 1fr));
      gap: 1.25rem;
    }

    .bn-grid-card {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      overflow: hidden;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      transition: transform .22s ease, box-shadow .22s ease, border-color .22s ease;
    }

    .bn-grid-card:hover {
      transform: translateY(-3px);
      border-color: #fdba74 !important;
      box-shadow: 0 14px 30px rgba(249, 115, 22, 0.12) !important;
    }

    .bn-grid-card.is-inactive {
      opacity: 0.7;
    }

    .bn-card-media {
      position: relative;
      height: 165px;
      overflow: hidden;
      background: #0f172a;
    }

    .bn-card-media img {
      width: 100%;
      height: 100%;
      object-fit: cover;
      display: block;
      transition: transform .35s ease;
    }

    .bn-grid-card:hover .bn-card-media img {
      transform: scale(1.04);
    }

    .bn-card-order {
      position: absolute;
      top: 10px;
      left: 10px;
      background: rgba(15, 23, 42, 0.78);
      color: #ffffff;
      font-size: 11px;
      font-weight: 800;
      padding: 3px 9px;
      border-radius: 8px;
    }

    .bn-card-status {
      position: absolute;
      top: 10px;
      right: 10px;
    }

    .bn-card-status span {
      font-size: 11px;
      font-weight: 750;
      padding: 3px 9px;
      border-radius: 8px;
      display: inline-block;
    }

    .bn-card-badge {
      position: absolute;
      bottom: 10px;
      left: 10px;
      background: #ea580c;
      color: #ffffff;
      font-size: 11px;
      font-weight: 800;
      padding: 3px 9px;
      border-radius: 6px;
    }

    .bn-card-body {
      padding: 16px 18px;
    }

    .bn-card-title {
      font-weight: 800;
      font-size: 15.5px;
      color: #0f172a;
      margin: 0 0 4px;
    }

    .bn-card-sub {
      font-size: 13px;
      color: #64748b;
      margin: 0 0 10px;
      line-height: 1.45;
    }

    .bn-card-schedule {
      font-size: 12px;
      color: #475569;
      background: #f8fafc;
      border: 1px solid #f1f5f9;
      padding: 7px 10px;
      border-radius: 8px;
      margin-bottom: 8px;
    }

    .bn-card-link {
      font-size: 12px;
      color: #64748b;
      display: flex;
      align-items: center;
      gap: 5px;
      min-width: 0;
    }

    .bn-card-link span:last-child {
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
    }

    .bn-card-foot {
      padding: 12px 16px;
      background: #f8fafc;
      border-top: 1px solid #f1f5f9;
      display: flex;
      flex-wrap: wrap;
      justify-content: space-between;
      align-items: center;
      gap: 8px;
    }

    @media (max-width: 1120px) {
      .bn-toolbar {
        grid-template-columns: repeat(2, minmax(0, 1fr));
      }

      .bn-field-search,
      .bn-toolbar-end {
        grid-column: 1 / -1;
      }
    }

    @media (max-width: 600px) {
      .bn-toolbar {
        grid-template-columns: minmax(0, 1fr);
      }
    }

    /* 7. Footer Settings (#footer-settings-section / .ft-*) */
    .ft-section {
      min-width: 0;
      max-width: 100%;
    }

    .ft-section .bs-header {
      flex-wrap: wrap;
      gap: 14px 20px;
    }

    .ft-save-btn {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      padding: 10px 22px;
      flex-shrink: 0;
    }

    .ft-top-grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 20px;
      align-items: start;
    }

    .ft-panel-card {
      min-width: 0;
      padding: 22px 24px;
      border: 1px solid #e2e8f0 !important;
      transition: border-color .2s ease, box-shadow .2s ease;
    }

    .ft-panel-card:hover {
      border-color: #fed7aa !important;
      box-shadow: 0 12px 28px rgba(15, 23, 42, 0.05) !important;
    }

    .ft-two-col {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 12px;
    }

    .ft-panel-card .bs-field {
      min-width: 0;
    }

    .ft-panel-card .bs-input {
      width: 100%;
      min-width: 0;
      font-size: 13.5px;
    }

    .ft-preview-box {
      margin-top: 14px;
      padding: 16px 18px;
      background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
      border-radius: 14px;
      color: #f8fafc;
      font-size: 12.5px;
      box-shadow: 0 8px 22px rgba(15, 23, 42, 0.14);
      overflow-wrap: anywhere;
    }

    .ft-preview-head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
      margin-bottom: 10px;
      padding-bottom: 8px;
      border-bottom: 1px solid rgba(255, 255, 255, 0.12);
    }

    .ft-preview-head strong {
      color: #fb923c;
      font-size: 12.5px;
      display: inline-flex;
      align-items: center;
      gap: 6px;
    }

    .ft-live-pill {
      font-size: 10px;
      font-weight: 800;
      padding: 2px 8px;
      border-radius: 999px;
      background: rgba(16, 185, 129, 0.18);
      color: #6ee7b7;
      letter-spacing: 0.04em;
    }

    .ft-preview-grid {
      display: grid;
      grid-template-columns: minmax(0, 1.2fr) minmax(0, 1fr);
      gap: 14px;
    }

    .ft-preview-brand {
      font-weight: 800;
      font-size: 13.5px;
      color: #ffffff;
      margin-bottom: 4px;
    }

    .ft-preview-desc {
      color: #cbd5e1;
      line-height: 1.45;
      margin-bottom: 7px;
      font-size: 12px;
    }

    .ft-preview-hotline {
      color: #fb923c;
      font-weight: 800;
    }

    .ft-preview-col-title {
      font-weight: 750;
      color: #e2e8f0;
      margin-bottom: 5px;
    }

    .ft-preview-meta {
      color: #cbd5e1;
      font-size: 12px;
      line-height: 1.5;
    }

    @media (max-width: 1080px) {
      .ft-top-grid {
        grid-template-columns: minmax(0, 1fr);
      }
    }

    @media (max-width: 640px) {
      .ft-two-col,
      .ft-preview-grid {
        grid-template-columns: minmax(0, 1fr);
      }

      #reviews-section.reviews-panel {
        padding: 16px;
      }

      .content > .table-panel .panel-heading {
        padding: 16px;
      }
    }

    @media (max-width: 640px) {
      #stats-section {
        padding: 16px;
        border-radius: 18px;
      }

      #stats-section .st-header {
        align-items: stretch;
        gap: 14px;
        padding-bottom: 16px;
        margin-bottom: 16px;
      }

      #stats-section .st-header > div:first-child {
        min-width: 0;
        flex: 1 1 100%;
      }

      #stats-section .st-header .bs-header-title {
        align-items: flex-start;
        gap: 9px;
        font-size: 17px;
        line-height: 1.35;
      }

      #stats-section .st-header .bs-header-icon {
        flex: 0 0 auto;
      }

      #stats-section .st-header .bs-header-desc {
        margin-top: 8px;
        font-size: 12px;
        line-height: 1.55;
      }

      #stats-section .st-toolbar {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        width: 100%;
        gap: 8px;
        padding: 9px;
      }

      #stats-section .st-control-input,
      #stats-section .st-date-group {
        grid-column: 1 / -1;
        width: 100%;
        min-width: 0;
      }

      #stats-section .st-date-group {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr);
        gap: 6px 10px;
        height: auto;
        padding: 9px 10px;
      }

      #stats-section .st-date-group input[type="date"] {
        width: 100%;
        min-width: 0;
      }

      #stats-section .st-date-sep {
        display: none;
      }

      #stats-section .st-btn-reset,
      #stats-section .st-btn-export {
        justify-content: center;
        min-width: 0;
        padding-right: 8px;
        padding-left: 8px;
      }

      #stats-section .st-kpi-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
      }

      #stats-section .st-kpi-card {
        min-width: 0;
        padding: 13px;
      }

      #stats-section .st-kpi-label {
        font-size: 10px;
      }

      #stats-section .st-kpi-icon {
        width: 32px;
        height: 32px;
      }

      #stats-section .st-kpi-value {
        font-size: clamp(1rem, 5vw, 1.35rem);
        overflow-wrap: anywhere;
      }

      #stats-section .st-charts-row,
      #stats-section .st-details-row {
        grid-template-columns: minmax(0, 1fr);
        gap: 12px;
      }

      #stats-section .st-panel {
        min-width: 0;
        padding: 15px 13px;
      }

      #stats-section .st-panel-head {
        align-items: flex-start;
      }

      #stats-section .st-panel-title {
        min-width: 0;
        font-size: 13px;
        line-height: 1.4;
      }
    }

    @media (max-width: 360px) {
      #stats-section .st-kpi-grid {
        grid-template-columns: minmax(0, 1fr);
      }
    }
  </style>