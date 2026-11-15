import { Fragment } from "react";
import { Link } from "@/navigation";
import type { ContentBlock, TextRun } from "../domain/StorePage";

const LINK = "underline underline-offset-2 text-saffron-ink hover:text-garden";

/** One run: plain text, bold, or a link already checked by the domain (`toPageLink`). */
function Run({ run }: { run: TextRun }) {
  const text = run.bold ? <strong className="font-semibold">{run.text}</strong> : run.text;
  const href = run.href;
  if (!href) return <>{text}</>;
  if (href.startsWith("https://"))
    return (
      <a href={href} target="_blank" rel="noopener noreferrer" className={LINK}>
        {text}
      </a>
    );
  // Store paths: "/contact" gets the current language; "/en/contact" is used as written.
  if (href.startsWith("/") && !/^\/(en|ar)(\/|$|[?#])/.test(href))
    return (
      <Link href={href} className={LINK}>
        {text}
      </Link>
    );
  return (
    <a href={href} className={LINK}>
      {text}
    </a>
  );
}

const Runs = ({ runs }: { runs: TextRun[] }) => (
  <>
    {runs.map((run, i) => (
      <Run key={i} run={run} />
    ))}
  </>
);

/** Store page text as headings, paragraphs and lists; never HTML. */
const PageText = ({ blocks }: { blocks: ContentBlock[] }) => (
  <>
    {blocks.map((block, i) => (
      <Fragment key={i}>
        {block.kind === "heading" &&
          (block.level === 2 ? (
            <h2 className="font-display text-2xl mt-8 mb-3 first:mt-0">{block.text}</h2>
          ) : (
            <h3 className="font-display text-xl mt-6 mb-2 first:mt-0">{block.text}</h3>
          ))}
        {block.kind === "paragraph" && (
          <p className="mb-4 leading-relaxed whitespace-pre-line">
            <Runs runs={block.runs} />
          </p>
        )}
        {block.kind === "list" &&
          (() => {
            const Tag = block.ordered ? "ol" : "ul";
            return (
              <Tag className={`mb-4 ps-6 flex flex-col gap-1.5 leading-relaxed ${block.ordered ? "list-decimal" : "list-disc"}`}>
                {block.items.map((item, j) => (
                  <li key={j} className="whitespace-pre-line">
                    <Runs runs={item} />
                  </li>
                ))}
              </Tag>
            );
          })()}
      </Fragment>
    ))}
  </>
);

export default PageText;
