import { useState } from 'react';
import type { ValueType } from '@/lib/report-format';
import { formatCompact, formatValue } from '@/lib/report-format';

export type ChartPoint = { label: string; values: number[] };

export type ChartData = {
    type: 'bar' | 'line';
    series: string[];
    value_type: ValueType;
    points: ChartPoint[];
};

/** Categorical slots in fixed order (validated reference palette, light mode). */
const SERIES_COLORS = ['#257de0', '#f47230'];

const WIDTH = 720;
const HEIGHT = 260;
const PAD = { top: 16, right: 16, bottom: 44, left: 64 };

function niceMax(value: number): number {
    if (value <= 0) {
        return 1;
    }

    const magnitude = 10 ** Math.floor(Math.log10(value));
    const step =
        [1, 2, 2.5, 5, 10].find(
            (candidate) => candidate * magnitude >= value,
        ) ?? 10;

    return step * magnitude;
}

/**
 * Single-axis bar or line chart in plain SVG with a hover tooltip. One series needs no legend;
 * two series get a legend. Values below zero are clamped to the baseline (reports here are non-negative).
 */
export function Chart({
    data,
    height = HEIGHT,
}: {
    data: ChartData;
    height?: number;
}) {
    const [hover, setHover] = useState<number | null>(null);
    const points = data.points;

    if (points.length === 0) {
        return (
            <p className="py-10 text-center text-sm text-slate-500">
                No data for this period.
            </p>
        );
    }

    const plotWidth = WIDTH - PAD.left - PAD.right;
    const plotHeight = height - PAD.top - PAD.bottom;
    const max = niceMax(
        Math.max(...points.flatMap((point) => point.values), 0),
    );
    const y = (value: number) =>
        PAD.top + plotHeight - (Math.max(0, value) / max) * plotHeight;
    const band = plotWidth / points.length;
    const x = (index: number) => PAD.left + band * index + band / 2;
    const ticks = [0, 0.25, 0.5, 0.75, 1].map((fraction) => fraction * max);
    const labelEvery = Math.max(1, Math.ceil(points.length / 12));
    const seriesCount = data.series.length;
    const barWidth = Math.min(36, (band * 0.7) / seriesCount);
    const hovered = hover !== null ? points[hover] : null;

    return (
        <div className="overflow-x-auto">
            <div className="relative min-w-[560px]">
                {seriesCount > 1 && (
                    <div className="mb-2 flex flex-wrap gap-4 text-xs text-slate-600">
                        {data.series.map((name, index) => (
                            <span
                                key={name}
                                className="inline-flex items-center gap-1.5"
                            >
                                <span
                                    className="size-2.5 rounded-sm"
                                    style={{
                                        backgroundColor: SERIES_COLORS[index],
                                    }}
                                />
                                {name}
                            </span>
                        ))}
                    </div>
                )}
                <svg
                    viewBox={`0 0 ${WIDTH} ${height}`}
                    className="w-full"
                    role="img"
                    aria-label={`${data.series.join(' and ')} chart`}
                    onMouseLeave={() => setHover(null)}
                >
                    {ticks.map((tick) => (
                        <g key={tick}>
                            <line
                                x1={PAD.left}
                                x2={WIDTH - PAD.right}
                                y1={y(tick)}
                                y2={y(tick)}
                                className="stroke-slate-200"
                                strokeWidth={1}
                            />
                            <text
                                x={PAD.left - 8}
                                y={y(tick) + 4}
                                textAnchor="end"
                                className="fill-slate-500 text-[11px]"
                            >
                                {formatCompact(tick, data.value_type)}
                            </text>
                        </g>
                    ))}

                    {points.map((point, index) =>
                        index % labelEvery === 0 ? (
                            <text
                                key={`label-${index}`}
                                x={x(index)}
                                y={height - PAD.bottom + 18}
                                textAnchor="middle"
                                className="fill-slate-500 text-[11px]"
                            >
                                {point.label.length > 14
                                    ? `${point.label.slice(0, 13)}…`
                                    : point.label}
                            </text>
                        ) : null,
                    )}

                    {data.type === 'bar'
                        ? points.map((point, index) =>
                              point.values.map((value, series) => {
                                  const left =
                                      x(index) -
                                      (barWidth * seriesCount) / 2 +
                                      series * barWidth +
                                      1;
                                  const top = y(value);
                                  const barHeight = Math.max(
                                      0,
                                      PAD.top + plotHeight - top,
                                  );

                                  return (
                                      <path
                                          key={`${index}-${series}`}
                                          d={
                                              barHeight < 4
                                                  ? `M${left},${top} h${barWidth - 2} v${barHeight} h${-(barWidth - 2)} Z`
                                                  : `M${left},${top + 4} q0,-4 4,-4 h${barWidth - 10} q4,0 4,4 v${barHeight - 4} h${-(barWidth - 2)} Z`
                                          }
                                          fill={SERIES_COLORS[series]}
                                          opacity={
                                              hover === null || hover === index
                                                  ? 1
                                                  : 0.45
                                          }
                                      />
                                  );
                              }),
                          )
                        : data.series.map((_, series) => (
                              <g key={series}>
                                  <polyline
                                      points={points
                                          .map(
                                              (point, index) =>
                                                  `${x(index)},${y(point.values[series] ?? 0)}`,
                                          )
                                          .join(' ')}
                                      fill="none"
                                      stroke={SERIES_COLORS[series]}
                                      strokeWidth={2}
                                      strokeLinejoin="round"
                                  />
                                  {hover !== null && (
                                      <circle
                                          cx={x(hover)}
                                          cy={y(
                                              points[hover].values[series] ?? 0,
                                          )}
                                          r={4.5}
                                          fill={SERIES_COLORS[series]}
                                          className="stroke-white"
                                          strokeWidth={2}
                                      />
                                  )}
                              </g>
                          ))}

                    {data.type === 'line' && hover !== null && (
                        <line
                            x1={x(hover)}
                            x2={x(hover)}
                            y1={PAD.top}
                            y2={PAD.top + plotHeight}
                            className="stroke-slate-300"
                            strokeDasharray="3 3"
                        />
                    )}

                    {points.map((_, index) => (
                        <rect
                            key={`hit-${index}`}
                            x={PAD.left + band * index}
                            y={PAD.top}
                            width={band}
                            height={plotHeight}
                            fill="transparent"
                            onMouseEnter={() => setHover(index)}
                        />
                    ))}
                </svg>

                {hovered && hover !== null && (
                    <div
                        className="pointer-events-none absolute top-2 z-10 -translate-x-1/2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs shadow-md"
                        style={{ left: `${(x(hover) / WIDTH) * 100}%` }}
                    >
                        <p className="font-medium text-slate-900">
                            {hovered.label}
                        </p>
                        {data.series.map((name, series) => (
                            <p
                                key={name}
                                className="flex items-center gap-1.5 text-slate-600"
                            >
                                <span
                                    className="size-2 rounded-sm"
                                    style={{
                                        backgroundColor: SERIES_COLORS[series],
                                    }}
                                />
                                {seriesCount > 1 && `${name}: `}
                                <span className="font-medium text-slate-900 tabular-nums">
                                    {formatValue(
                                        hovered.values[series],
                                        data.value_type,
                                    )}
                                </span>
                            </p>
                        ))}
                    </div>
                )}
            </div>
        </div>
    );
}
