/**
 * Helpers for the rolling average analyses the server sends (AttendanceAnalysisService, RollingAverageResource):
 * [{ user_id, rolling_attendance, weighted_rolling_average, trend, below_threshold, threshold, activities_analyzed, ... }].
 */

/** Average rolling (moving) average attendance (0-100), or null. */
export function averageRolling(analyses) {
    const values = analyses.map((analysis) => analysis.rolling_attendance).filter((value) => value !== null && value !== undefined);
    return values.length ? Math.round((values.reduce((sum, value) => sum + value, 0) / values.length) * 100) / 100 : null;
}

/** Flagged by the pipeline: moving average attendance below the threshold (75%). */
export const isBelowThreshold = (analysis) => Boolean(analysis?.below_threshold);

/** The participants below the threshold. */
export const belowThreshold = (analyses) => analyses.filter(isBelowThreshold);

/** The threshold the server uses (75 unless configured otherwise). */
export const alertThreshold = (analyses) => Math.round(analyses.find((analysis) => analysis.threshold)?.threshold ?? 75);
