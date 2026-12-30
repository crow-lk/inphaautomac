<div class="sms-zero-balance-banner" role="alert">
    <span>Your SMS balance is 0 credits. Buy a package to activate the SMS service.</span>
    <a href="{{ $packagesUrl }}">Buy SMS package</a>
</div>
<style>
    .sms-zero-balance-banner { width: 100%; box-sizing: border-box; display: flex; align-items: center; justify-content: center; flex-wrap: wrap; gap: .5rem 1rem; padding: .75rem 1rem; background: #fff7ed; border-bottom: 1px solid #fdba74; color: #9a3412; font-size: .875rem; font-weight: 600; text-align: center; }
    .sms-zero-balance-banner a { color: #92400e; text-decoration: underline; text-underline-offset: 2px; }
    .dark .sms-zero-balance-banner { background: #431407; border-color: #9a3412; color: #fed7aa; }
    .dark .sms-zero-balance-banner a { color: #fde68a; }
</style>
