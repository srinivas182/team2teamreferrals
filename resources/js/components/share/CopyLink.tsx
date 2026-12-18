import { Copy, Link2 } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';

/** A link to share, with a copy button. */
export function CopyLink({ url, label }: { url: string; label?: string }) {
    const [copied, setCopied] = useState(false);
    return (
        <div className="flex flex-wrap items-center gap-2">
            {label && (
                <span className="inline-flex items-center gap-1 text-sm font-medium">
                    <Link2 className="size-4 text-primary" aria-hidden /> {label}
                </span>
            )}
            <code className="max-w-full truncate rounded bg-bg px-2 py-1 text-sm">{url}</code>
            <Button
                size="sm"
                variant="secondary"
                onClick={() =>
                    void navigator.clipboard.writeText(url).then(() => {
                        setCopied(true);
                        setTimeout(() => setCopied(false), 2000);
                    })
                }
            >
                <Copy /> {copied ? 'Copied' : 'Copy'}
            </Button>
        </div>
    );
}
