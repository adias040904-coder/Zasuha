import { router } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { destroy } from '@/routes/analyses';

export function DeleteAnalysisButton({
    id,
    compact = false,
}: {
    id: number;
    compact?: boolean;
}) {
    const [processing, setProcessing] = useState(false);

    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button
                    variant={compact ? 'ghost' : 'outline'}
                    size={compact ? 'icon' : 'default'}
                    aria-label="Удалить анализ"
                >
                    <Trash2 />
                    {!compact && 'Удалить'}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>Удалить анализ №{id}?</DialogTitle>
                <DialogDescription>
                    Результат и карта будут удалены без возможности
                    восстановления.
                </DialogDescription>
                <DialogFooter className="gap-2">
                    <DialogClose asChild>
                        <Button variant="secondary">Отмена</Button>
                    </DialogClose>
                    <Button
                        variant="destructive"
                        disabled={processing}
                        onClick={() =>
                            router.delete(destroy(id).url, {
                                onStart: () => setProcessing(true),
                                onFinish: () => setProcessing(false),
                            })
                        }
                    >
                        Удалить
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
