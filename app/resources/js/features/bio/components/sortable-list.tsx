import {
  closestCenter,
  DndContext,
  type DragEndEvent,
  KeyboardSensor,
  PointerSensor,
  useSensor,
  useSensors,
} from "@dnd-kit/core";
import {
  arrayMove,
  SortableContext,
  sortableKeyboardCoordinates,
  useSortable,
  verticalListSortingStrategy,
} from "@dnd-kit/sortable";
import { CSS } from "@dnd-kit/utilities";
import { GripVerticalIcon } from "lucide-react";
import { cn } from "@/shared/lib/utils";

export { arrayMove };

type SortableId = string | number;

interface SortableListProps {
  ids: SortableId[];
  onReorder: (oldIndex: number, newIndex: number) => void;
  className?: string;
  children: React.ReactNode;
}

/**
 * Wraps a vertical list in a drag-and-drop context. The `ids` array must match
 * the rendered `SortableRow` ids in order; `onReorder` receives the moved item's
 * old and new index so the caller can persist the new order.
 */
export function SortableList({ ids, onReorder, className, children }: SortableListProps) {
  const sensors = useSensors(
    useSensor(PointerSensor, { activationConstraint: { distance: 5 } }),
    useSensor(KeyboardSensor, { coordinateGetter: sortableKeyboardCoordinates }),
  );

  const onDragEnd = (event: DragEndEvent) => {
    const { active, over } = event;

    if (!over || active.id === over.id) {
      return;
    }

    const oldIndex = ids.indexOf(active.id as SortableId);
    const newIndex = ids.indexOf(over.id as SortableId);

    if (oldIndex === -1 || newIndex === -1) {
      return;
    }

    onReorder(oldIndex, newIndex);
  };

  return (
    <DndContext sensors={sensors} collisionDetection={closestCenter} onDragEnd={onDragEnd}>
      <SortableContext items={ids} strategy={verticalListSortingStrategy}>
        <div className={className}>{children}</div>
      </SortableContext>
    </DndContext>
  );
}

interface SortableRowProps {
  id: SortableId;
  className?: string;
  children: React.ReactNode;
}

/**
 * A single draggable row. Renders a grip handle (the only drag activator, so
 * clicks elsewhere in the row behave normally) followed by `children`.
 */
export function SortableRow({ id, className, children }: SortableRowProps) {
  const { attributes, listeners, setNodeRef, transform, transition, isDragging } = useSortable({
    id,
  });

  const style: React.CSSProperties = {
    transform: CSS.Transform.toString(transform),
    transition,
  };

  return (
    <div
      ref={setNodeRef}
      style={style}
      className={cn(isDragging && "relative z-10 opacity-80", className)}
    >
      <button
        type="button"
        aria-label="Drag to reorder"
        className="-ml-1 flex shrink-0 cursor-grab touch-none items-center text-muted-foreground/50 transition-colors hover:text-muted-foreground focus-visible:outline-none active:cursor-grabbing"
        {...attributes}
        {...listeners}
      >
        <GripVerticalIcon className="size-4" />
      </button>
      {children}
    </div>
  );
}
