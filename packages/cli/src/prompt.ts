import { Buffer } from "node:buffer";

const CTRL_C = String.fromCharCode(3); // ETX
const CTRL_D = String.fromCharCode(4); // EOT
const DEL = String.fromCharCode(127);
const BACKSPACE = String.fromCharCode(8);

const SUBMIT = new Set(["\r", "\n", CTRL_D]);
const DELETE = new Set([DEL, BACKSPACE]);

/**
 * Reads a single line from a TTY without echoing it — for secrets like tokens.
 * Uses raw mode so keystrokes never reach the terminal. Callers should check
 * `process.stdin.isTTY` before using this for non-interactive input.
 */
export function promptSecret(label: string): Promise<string> {
  return new Promise((resolve) => {
    const { stdin, stdout } = process;

    stdout.write(label);
    stdin.setRawMode(true);
    stdin.resume();

    let input = "";

    const finish = (): void => {
      stdin.setRawMode(false);
      stdin.pause();
      stdin.removeListener("data", onData);
      stdout.write("\n");
    };

    const onData = (chunk: Buffer): void => {
      for (const char of chunk.toString("utf8")) {
        if (char === CTRL_C) {
          finish();
          process.exit(130);
        }

        if (SUBMIT.has(char)) {
          finish();
          resolve(input);

          return;
        }

        if (DELETE.has(char)) {
          input = input.slice(0, -1);
          continue;
        }

        if (char >= " ") {
          input += char;
        }
      }
    };

    stdin.on("data", onData);
  });
}
