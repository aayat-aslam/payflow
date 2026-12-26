import { useEffect, useState } from 'react';
import api from '../services/api';

/** The signed-in user. `user` is null until loaded. */
export default function useCurrentUser() {
    const [user, setUser] = useState(null);
    const [failed, setFailed] = useState(false);
    const [attempt, setAttempt] = useState(0);

    useEffect(() => {
        let active = true;

        api.get('/auth/me')
            .then((response) => {
                if (active) {
                    setUser(response.data.data.user);
                }
            })
            .catch(() => {
                if (active) {
                    setFailed(true);
                }
            });

        return () => {
            active = false;
        };
    }, [attempt]);

    return {
        user,
        failed,
        retry: () => {
            setFailed(false);
            setAttempt((current) => current + 1);
        },
    };
}
