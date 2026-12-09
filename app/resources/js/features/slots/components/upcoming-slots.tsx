interface AvailableSlot {
  datetime: string;
  timestamp_ms: number;
  label: string;
}

export function UpcomingSlots({ availableSlots }: { availableSlots: AvailableSlot[] }) {
  if (availableSlots.length === 0) {
    return <p className="text-sm text-muted-foreground">No upcoming slots.</p>;
  }

  return (
    <ol className="flex flex-col">
      {availableSlots.map((slot, i) => {
        return (
          <li
            key={slot.timestamp_ms}
            className="flex items-center gap-2 py-0.5 font-mono text-xs text-muted-foreground"
          >
            <span>{i + 1}.</span>
            <span>{slot.label}</span>
          </li>
        );
      })}
    </ol>
  );
}
