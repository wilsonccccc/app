import { Skeleton } from "@zilfu/ui/skeleton";

export function PostsSkeleton() {
  return (
    <div className="flex flex-col gap-4">
      {[1, 2, 3].map((i) => {
        return <Skeleton key={i} className="h-32 w-full rounded-xl" />;
      })}
    </div>
  );
}
