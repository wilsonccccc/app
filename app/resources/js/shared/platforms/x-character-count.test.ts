import { describe, expect, it } from "vitest";
import { xCharacterCount } from "./x-character-count";

const DAY_35_POST = `Day 35/100: Building Zilfu in public

🚢 Shipped something: ✅
💬 Replied to every comment: ✅
🗣️ Talked to a user: ❌
✍️ Posted content: ✅
🚶 Took a walk: ✅
📱 Screen time under 8h: ❌

Honest note: Shipped early, spent the rest fixing what I shipped.

🎯 Road to 1000 followers`;

describe("xCharacterCount", () => {
  it("counts the rejected day 35 post as one character over X's limit", () => {
    expect(DAY_35_POST.length).toBe(276);
    expect(xCharacterCount(DAY_35_POST)).toBe(281);
  });

  it("counts a composed emoji as two characters", () => {
    expect(xCharacterCount("🗣️")).toBe(2);
  });

  it("counts Latin text as one and CJK characters as two", () => {
    expect(xCharacterCount("Zilfu 投稿")).toBe(10);
  });
});
