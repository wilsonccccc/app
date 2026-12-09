import satori from "satori";
import textFontSource from "../../../../fonts/BricolageGrotesque-opsz14-500.ttf?url&inline";
import displayFontSource from "../../../../fonts/BricolageGrotesque-opsz96-600.ttf?url&inline";
import { SHARE_IMAGE_HEIGHT, SHARE_IMAGE_WIDTH, type ShareChartImageInput } from "./share-image";

type Point = { x: number; y: number };
type ChartFrame = { x: number; y: number; width: number; height: number };

function safeColor(value: string): string {
  return /^#[\da-f]{6}$/i.test(value) ? value : "#71717a";
}

function formatDateRange(from: string, to: string): string {
  const formatter = new Intl.DateTimeFormat("en", {
    month: "short",
    day: "numeric",
    year: "numeric",
    timeZone: "UTC",
  });

  const start = formatter.format(new Date(`${from}T00:00:00Z`));
  const end = formatter.format(new Date(`${to}T00:00:00Z`));

  return start === end ? start : `${start} — ${end}`;
}

function truncate(value: string, maxLength: number): string {
  return value.length > maxLength ? `${value.slice(0, maxLength - 1).trimEnd()}…` : value;
}

function fontBuffer(source: string): ArrayBuffer {
  const encoded = source.slice(source.indexOf(",") + 1);
  const binary = atob(encoded);
  const bytes = new Uint8Array(binary.length);

  for (let index = 0; index < binary.length; index += 1) {
    bytes[index] = binary.charCodeAt(index);
  }

  return bytes.buffer;
}

const fonts = [
  {
    name: "Bricolage Grotesque",
    data: fontBuffer(displayFontSource),
    weight: 600 as const,
    style: "normal" as const,
  },
  {
    name: "Bricolage Grotesque",
    data: fontBuffer(textFontSource),
    weight: 500 as const,
    style: "normal" as const,
  },
];

function pointSegments(
  values: Array<number | null>,
  variant: "area" | "line",
  chart: ChartFrame,
): Point[][] {
  const readings = values.filter((value): value is number => {
    return value !== null;
  });

  if (readings.length === 0) {
    return [];
  }

  const highest = Math.max(...readings);
  const lowest = variant === "area" ? 0 : Math.min(...readings);
  const span = highest - lowest;
  const segments: Point[][] = [];
  let current: Point[] = [];

  values.forEach((value, index) => {
    if (value === null) {
      if (current.length > 0) {
        segments.push(current);
        current = [];
      }

      return;
    }

    const ratio =
      span === 0 ? (highest === 0 && variant === "area" ? 0 : 0.5) : (value - lowest) / span;

    const x = chart.x + (index / Math.max(values.length - 1, 1)) * chart.width;
    const y = chart.y + chart.height - ratio * chart.height;

    current.push({ x, y });
  });

  if (current.length > 0) {
    segments.push(current);
  }

  return segments;
}

function smoothPath(points: Point[]): string {
  if (points.length === 0) {
    return "";
  }

  if (points.length === 1) {
    return `M ${points[0].x.toFixed(1)} ${points[0].y.toFixed(1)} l 0.1 0`;
  }

  let path = `M ${points[0].x.toFixed(1)} ${points[0].y.toFixed(1)}`;

  for (let index = 1; index < points.length; index += 1) {
    const previous = points[index - 1];
    const point = points[index];
    const middleX = (previous.x + point.x) / 2;

    path += ` C ${middleX.toFixed(1)} ${previous.y.toFixed(1)}, ${middleX.toFixed(1)} ${point.y.toFixed(1)}, ${point.x.toFixed(1)} ${point.y.toFixed(1)}`;
  }

  return path;
}

function Chart({ input, color }: { input: ShareChartImageInput; color: string }) {
  const chart = { x: 54, y: 222, width: 1092, height: 300 };
  const baseline = chart.y + chart.height;
  const segments = pointSegments(input.values, input.variant, chart);

  return (
    <svg
      width={SHARE_IMAGE_WIDTH}
      height={SHARE_IMAGE_HEIGHT}
      viewBox={`0 0 ${SHARE_IMAGE_WIDTH} ${SHARE_IMAGE_HEIGHT}`}
      style={{ position: "absolute", inset: 0 }}
    >
      <defs>
        <linearGradient id="share-chart-fill" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0%" stopColor={color} stopOpacity="0.3" />
          <stop offset="100%" stopColor={color} stopOpacity="0.02" />
        </linearGradient>
      </defs>

      {segments.map((segment, index) => {
        const first = segment[0];
        const last = segment[segment.length - 1];

        return (
          <path
            key={`fill-${index}`}
            d={`${smoothPath(segment)} L ${last.x.toFixed(1)} ${baseline} L ${first.x.toFixed(1)} ${baseline} Z`}
            fill="url(#share-chart-fill)"
          />
        );
      })}

      {segments.map((segment, index) => {
        return (
          <path
            key={`line-${index}`}
            d={smoothPath(segment)}
            fill="none"
            stroke={color}
            strokeWidth="4"
            strokeLinecap="round"
            strokeLinejoin="round"
          />
        );
      })}
    </svg>
  );
}

function TrendArrow({ direction, color }: { direction: "up" | "down"; color: string }) {
  return (
    <svg width="25" height="25" viewBox="0 0 24 24" style={{ marginRight: 7 }}>
      <path
        d={direction === "up" ? "M5 19 19 5 M13 5h6v6" : "M5 5 19 19 M13 19h6v-6"}
        fill="none"
        stroke={color}
        strokeWidth="2.4"
        strokeLinecap="round"
        strokeLinejoin="round"
      />
    </svg>
  );
}

function ShareChartTemplate({ input }: { input: ShareChartImageInput }) {
  const color = safeColor(input.color);
  const accountName = truncate(input.accountName, 34);
  const accountHandle = input.accountHandle ? truncate(input.accountHandle, 26) : null;
  const initial = accountName.trim().slice(0, 1).toUpperCase() || "Z";
  const trendColor = input.trend?.direction === "up" ? "#34d399" : "#fb7185";

  return (
    <div
      style={{
        position: "relative",
        display: "flex",
        width: SHARE_IMAGE_WIDTH,
        height: SHARE_IMAGE_HEIGHT,
        overflow: "hidden",
        backgroundImage: "linear-gradient(145deg, #191919 0%, #111111 100%)",
        color: "#fafafa",
        fontFamily: "Bricolage Grotesque",
      }}
    >
      <Chart input={input} color={color} />

      <div
        style={{
          position: "absolute",
          top: 50,
          left: 54,
          display: "flex",
          flexDirection: "column",
        }}
      >
        <div
          style={{
            display: "flex",
            color: "#a1a1aa",
            fontSize: 23,
            fontWeight: 600,
            letterSpacing: 2.6,
            textTransform: "uppercase",
          }}
        >
          {truncate(input.metricLabel, 30)}
        </div>

        <div style={{ display: "flex", alignItems: "flex-end", marginTop: 10 }}>
          <div
            style={{
              display: "flex",
              fontSize: 76,
              fontWeight: 600,
              lineHeight: 0.95,
              letterSpacing: -3,
            }}
          >
            {truncate(input.metricValue, 16)}
          </div>

          {input.trend && (
            <div
              style={{
                display: "flex",
                marginLeft: 24,
                paddingBottom: 5,
                color: trendColor,
                fontSize: 30,
                fontWeight: 600,
              }}
            >
              {input.trend.arrow && (
                <TrendArrow direction={input.trend.direction} color={trendColor} />
              )}
              {input.trend.text}
            </div>
          )}
        </div>
      </div>

      <div
        style={{
          position: "absolute",
          top: 48,
          right: 54,
          display: "flex",
          alignItems: "center",
        }}
      >
        <div style={{ display: "flex", flexDirection: "column", alignItems: "flex-end" }}>
          <div style={{ display: "flex", fontSize: 24, fontWeight: 600 }}>{accountName}</div>
          {accountHandle && (
            <div
              style={{
                display: "flex",
                marginTop: 3,
                color: "#a1a1aa",
                fontSize: 17,
                fontWeight: 500,
              }}
            >
              {accountHandle}
            </div>
          )}
        </div>

        <div
          style={{
            display: "flex",
            alignItems: "center",
            justifyContent: "center",
            width: 50,
            height: 50,
            marginLeft: 16,
            border: `2px solid ${color}`,
            borderRadius: 25,
            backgroundColor: "#242424",
            color: "#fafafa",
            fontSize: 23,
            fontWeight: 600,
          }}
        >
          {input.avatarUrl ? (
            <img
              src={input.avatarUrl}
              alt=""
              width={46}
              height={46}
              style={{ width: 46, height: 46, borderRadius: 23, objectFit: "cover" }}
            />
          ) : (
            initial
          )}
        </div>
      </div>

      <div
        style={{
          position: "absolute",
          right: 54,
          bottom: 34,
          left: 54,
          display: "flex",
          alignItems: "center",
          justifyContent: "space-between",
          color: "#a1a1aa",
          fontSize: 18,
          fontWeight: 500,
        }}
      >
        <div style={{ display: "flex" }}>{formatDateRange(input.from, input.to)}</div>
        <div style={{ display: "flex", color: "#71717a", fontSize: 17, fontWeight: 500 }}>
          Zilfu - https://zilfu.app
        </div>
      </div>
    </div>
  );
}

export async function renderShareChartSvg(input: ShareChartImageInput): Promise<string> {
  return satori(<ShareChartTemplate input={input} />, {
    width: SHARE_IMAGE_WIDTH,
    height: SHARE_IMAGE_HEIGHT,
    fonts,
  });
}
