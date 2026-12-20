import { readFileSync, writeFileSync, readdirSync } from "node:fs";
const { packages } = JSON.parse(readFileSync("package-lock.json", "utf8"));
const notices = Object.entries(packages)
  .filter(([dir, pkg]) => dir && !pkg.dev)
  .map(([dir, pkg]) => {
    const file = readdirSync(dir).find((name) =>
      /^license(\.md|\.txt)?$/i.test(name),
    );
    if (!file) throw Error("Missing license for " + dir);
    return (
      dir.slice(13) +
      " " +
      pkg.version +
      "\n" +
      readFileSync(dir + "/" + file, "utf8")
    );
  });
writeFileSync("dist/THIRD-PARTY.txt", notices.join("\n\n"));
