/**
 * Helpers for the rolling-average attendance predictions the server sends
 * (AttendancePredictionService::present): [{ user_id, predicted_attendance, risk, activities_analyzed, ... }].
 */

/** Risk is only counted for participants with enough history. */
export const MIN_ACTIVITIES_FOR_RISK = 3;

/** A prediction's risk, or null while the participant has too little history. */
export const riskOf = (prediction) => (prediction?.risk && prediction.activities_analyzed >= MIN_ACTIVITIES_FOR_RISK ? prediction.risk : null);

/** Low / moderate / high counts (participants with enough history). */
export function riskCounts(predictions) {
    const counted = predictions.filter((prediction) => riskOf(prediction));
    const count = (risk) => counted.filter((prediction) => prediction.risk === risk).length;
    return { analyzed: counted.length, low: count('low'), moderate: count('moderate'), high: count('high') };
}

/** Average predicted attendance (0-100), or null. */
export function averagePrediction(predictions) {
    const values = predictions.map((prediction) => prediction.predicted_attendance).filter((value) => value !== null && value !== undefined);
    return values.length ? Math.round((values.reduce((sum, value) => sum + value, 0) / values.length) * 100) / 100 : null;
}

/** Flagged by the pipeline: moving average attendance below the threshold (75%). */
export const isBelowThreshold = (prediction) => Boolean(prediction?.below_threshold);

/** The participants below the threshold. */
export const belowThreshold = (predictions) => predictions.filter(isBelowThreshold);

/** The threshold the server uses (75 unless configured otherwise). */
export const alertThreshold = (predictions) => Math.round(predictions.find((prediction) => prediction.threshold)?.threshold ?? 75);
