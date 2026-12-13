import { analyticsCall as call } from './api_call';

/**
 * Phase 4 endpoints (FlexStock Ultimate, Expansion_Ajax and Settings): forecast, margin, report builder, alerts,
 * Slack webhook. Errors carry the server `code` (forecast_disabled, ai_not_configured, ai_bad_spec, no_channel …).
 */

/** Best sellers' forecast: { horizon, method, alpha, items[] }. */
export const fetchForecastTop = ( { horizon = null, limit = 20 } = {} ) => call( 'ssgsw_analytics_forecast', { limit, ...( horizon ? { horizon } : {} ) } );

/** One SKU: { forecast: { points[{date,units,low,high}], history[{date,units}], backtest, stockout_date, … } }. */
export const fetchForecastSku = ( sku, horizon = null ) => call( 'ssgsw_analytics_forecast', { sku, ...( horizon ? { horizon } : {} ) } );

/** Accuracy on the last 14 days: { holdout, mape, wape, skus, items[] }. */
export const fetchForecastBacktest = ( limit = 20 ) => call( 'ssgsw_analytics_forecast_backtest', { limit } );

/** Margin report for a range ({ days } or { from, to }). */
export const fetchMargin = ( params = {} ) => call( 'ssgsw_analytics_margin', params );

/** Report builder choices: { dimensions, metrics, statuses, max_limit, max_days, max_dims, ai_configured, examples }. */
export const fetchReportOptions = () => call( 'ssgsw_analytics_report_options' );

/** Run a spec: { spec, columns, rows, totals, total_rows, truncated, from, to }. */
export const runReport = ( spec ) => call( 'ssgsw_analytics_report_run', { spec } );

/** Question → spec (AI) → rows. Same as runReport plus { question, ai }. */
export const askReport = ( question ) => call( 'ssgsw_analytics_report_ask', { question } );

/** Send a test alert to the enabled channels: { ok, channels, log }. */
export const sendTestAlert = () => call( 'ssgsw_analytics_alerts_test' );

/** Recent alerts: { enabled, next_run, log[] }. */
export const fetchAlertLog = ( limit = 10 ) => call( 'ssgsw_analytics_alerts_log', { limit } );

/** Save / remove the Slack webhook (stored encrypted; only { set, last4 } comes back). */
export const saveSlackWebhook = ( webhook ) => call( 'ssgsw_analytics_save_slack_webhook', { webhook } );
export const removeSlackWebhook = () => call( 'ssgsw_analytics_remove_slack_webhook' );
