import { Link, usePage } from '@inertiajs/react';
import { CitiesBoard, type CityBoard } from '@/components/owner/CitiesBoard';
import { SeoHead } from '@/components/seo/SeoHead';
import { Card } from '@/components/ui/card';
import { PortalLayout } from '@/layouts/PortalLayout';
import type { SharedProps } from '@/types/auth';
import type { Seo } from '@/types/seo';

/** Invite pros to the network's open cities: the same city list HQ uses, filtered by state, one invitation per row. */
export default function GroupInvite({
    group,
    owner,
    cities,
    inviteNote = null,
    seo,
}: {
    group: { slug: string; name: string };
    owner: boolean;
    cities: CityBoard | null;
    inviteNote?: string | null;
    seo: Seo;
}) {
    const { auth } = usePage<SharedProps>().props;
    return (
        <PortalLayout title={`Invite pros · ${group.name}`} user={{ name: auth.user?.name ?? '', team: '' }} isGroupOwner={owner}>
            <SeoHead seo={seo} />
            <p className="mb-2 max-w-3xl text-muted">
                Pick an open city, enter the pro’s name and email, and send. They get a personal email from you; when they accept, the city is theirs.
                Inviting many at once? Use the{' '}
                <Link href={`/app/group/${group.slug}/seat-map`} className="font-medium text-primary">
                    CSV upload on the seat map
                </Link>
                .
            </p>
            {cities ? (
                <CitiesBoard slug={group.slug} board={cities} note={inviteNote} />
            ) : (
                <Card className="mt-6 p-6 text-muted">This network’s territories aren’t cities, so invite pros from the seat map.</Card>
            )}
        </PortalLayout>
    );
}
