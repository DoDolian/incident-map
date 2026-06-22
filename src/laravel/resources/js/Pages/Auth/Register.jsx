import { router } from '@inertiajs/react';
import { useEffect } from 'react';

export default function Register() {
    useEffect(() => {
        router.visit('/?staff_register=1', { replace: true });
    }, []);

    return null;
}
