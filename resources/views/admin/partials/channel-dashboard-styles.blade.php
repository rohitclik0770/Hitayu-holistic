<style>
    .channel-hero,
    .channel-panel,
    .channel-stat {
        border: 0;
        border-radius: 18px;
        box-shadow: 0 8px 24px rgba(30, 41, 59, .08);
    }
    .channel-hero {
        overflow: hidden;
        color: #fff;
        background: linear-gradient(135deg, var(--channel-start), var(--channel-end));
    }
    .channel-hero .card-body,
    .channel-panel .card-body {
        padding: 26px;
    }
    .channel-hero-icon {
        width: 74px;
        height: 74px;
        display: grid;
        place-items: center;
        border-radius: 20px;
        background: rgba(255, 255, 255, .18);
        font-size: 34px;
    }
    .channel-stat .card-body {
        padding: 20px;
    }
    .channel-stat-icon {
        width: 46px;
        height: 46px;
        display: grid;
        place-items: center;
        border-radius: 14px;
        background: rgba(var(--bs-primary-rgb), .1);
        color: var(--bs-primary);
        font-size: 22px;
    }
    .channel-stat h3 {
        margin: 10px 0 2px;
    }
    .channel-table th {
        color: #6b7280;
        font-size: 11px;
        text-transform: uppercase;
    }
</style>
