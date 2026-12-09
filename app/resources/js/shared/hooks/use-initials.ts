export function useInitials(name: string): string {
  return name
    .split(" ")
    .map((w) => {
      return w[0];
    })
    .join("")
    .toUpperCase()
    .slice(0, 2);
}
