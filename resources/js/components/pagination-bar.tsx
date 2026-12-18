import { Button } from '@/components/ui/button';
import { useTranslations } from '@/hooks/use-translations';
import { type PaginatedData } from '@/types';
import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';

interface PaginationBarProps<T> {
    paginated: PaginatedData<T>;
}

export function PaginationBar<T>({ paginated }: PaginationBarProps<T>) {
    const { t } = useTranslations();

    if (paginated.last_page <= 1) {
        return null;
    }

    return (
        <div className="flex items-center justify-between gap-3 border-t px-4 py-2.5 text-xs">
            <p className="text-muted-foreground tabular-nums">
                {t('page_of')} <span className="text-foreground font-medium">{paginated.current_page}</span> {t('of')}{' '}
                <span className="text-foreground font-medium">{paginated.last_page}</span> ·{' '}
                <span className="text-foreground font-medium">{paginated.total}</span> {t('records')}
            </p>
            <div className="flex items-center gap-1.5">
                {paginated.prev_page_url ? (
                    <Button variant="outline" size="sm" asChild>
                        <Link href={paginated.prev_page_url} preserveState preserveScroll>
                            <ChevronLeft className="size-3.5" />
                            {t('previous')}
                        </Link>
                    </Button>
                ) : (
                    <Button variant="outline" size="sm" disabled>
                        <ChevronLeft className="size-3.5" />
                        {t('previous')}
                    </Button>
                )}

                {paginated.next_page_url ? (
                    <Button variant="outline" size="sm" asChild>
                        <Link href={paginated.next_page_url} preserveState preserveScroll>
                            {t('next')}
                            <ChevronRight className="size-3.5" />
                        </Link>
                    </Button>
                ) : (
                    <Button variant="outline" size="sm" disabled>
                        {t('next')}
                        <ChevronRight className="size-3.5" />
                    </Button>
                )}
            </div>
        </div>
    );
}
