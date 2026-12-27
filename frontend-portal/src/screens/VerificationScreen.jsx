/**
 * Verification documents screen (Representative self-service).
 *
 * Shows only the authenticated Representative's own personal and address
 * verification records: status, saved fields and uploaded file links. The
 * two document kinds and the status vocabulary (`submitted`, `approved`,
 * `rejected`) are the existing product model. The request-correction path is
 * the existing `rejected` status: the Representative sees it and can submit
 * the documents again from this screen.
 *
 * The client performs no authorization: the server derives the owner from
 * the session and refuses any other target id or role.
 */

import React, { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useResource } from '../hooks/useResource';
import { LoadingState, ErrorState } from '../components/StateBlocks';

const PERSONAL_FIELDS = [
    'firstname', 'lastname', 'tel', 'mobile', 'nationalcode', 'email', 'bank', 'shaba', 'type', 'description',
];

const ADDRESS_FIELDS = ['address', 'address2', 'state', 'postalcode'];

function emptyValues(fields) {
    const out = {};
    fields.forEach((key) => {
        out[key] = '';
    });
    return out;
}

function valuesFromServer(kind, data) {
    const fields = kind === 'personal' ? PERSONAL_FIELDS : ADDRESS_FIELDS;
    const out = emptyValues(fields);
    const source = data && data[kind] && data[kind].fields ? data[kind].fields : {};
    fields.forEach((key) => {
        out[key] = source[key] === undefined || source[key] === null ? '' : String(source[key]);
    });
    return out;
}

function statusLabel(t, status) {
    const key = typeof status === 'string' && status !== '' ? status : 'not_submitted';
    return t('verification.status.' + key, { defaultValue: key });
}

function fileErrorKey(reason) {
    if (reason === 'sma_portal_verification_invalid_fields' || reason === 'sma_portal_verification_invalid_kind') {
        return 'verification.invalidFields';
    }
    if (
        reason === 'sma_portal_verification_file_required'
        || reason === 'sma_portal_verification_invalid_file_type'
        || reason === 'sma_portal_verification_file_too_large'
        || reason === 'sma_portal_verification_upload_failed'
    ) {
        return 'verification.invalidFile';
    }
    return 'verification.failed';
}

/**
 * @param {{api: Object}} props
 * @returns {JSX.Element} Verification section.
 */
export function VerificationScreen({ api }) {
    const { t } = useTranslation();
    const resource = useResource(api.getVerification);
    const [values, setValues] = useState({
        personal: emptyValues(PERSONAL_FIELDS),
        address: emptyValues(ADDRESS_FIELDS),
    });
    const [files, setFiles] = useState({ personal: null, address: null });
    const [busyKind, setBusyKind] = useState('');
    const [notice, setNotice] = useState('');
    const [error, setError] = useState('');

    const data = resource.status === 'ready' && resource.data ? resource.data : null;

    useEffect(() => {
        if (!data) {
            return;
        }
        setValues({
            personal: valuesFromServer('personal', data),
            address: valuesFromServer('address', data),
        });
    }, [data]);

    function setField(kind, key, value) {
        setValues((previous) => ({
            ...previous,
            [kind]: { ...previous[kind], [key]: value },
        }));
    }

    function submit(kind, event) {
        event.preventDefault();
        setNotice('');
        setError('');
        const file = files[kind];
        if (!file) {
            setError(t('verification.invalidFile'));
            return;
        }
        setBusyKind(kind);
        Promise.resolve()
            .then(() => api.submitVerification(kind, values[kind], file))
            .then(() => {
                setNotice(t('verification.saved'));
                setFiles((previous) => ({ ...previous, [kind]: null }));
                resource.retry();
            })
            .catch((caught) => {
                const reason = caught && caught.reason ? caught.reason : '';
                setError(t(fileErrorKey(reason)));
            })
            .finally(() => setBusyKind(''));
    }

    function renderKind(kind, fields, titleKey) {
        const record = data && data[kind] ? data[kind] : {};
        const uploaded = Array.isArray(record.files) ? record.files : [];
        const list = kind === 'personal' ? PERSONAL_FIELDS : ADDRESS_FIELDS;

        return (
            <div className="sma-portal-panel" data-testid={'portal-verification-' + kind}>
                <h3>{t(titleKey)}</h3>
                <dl className="sma-portal-defs">
                    <div>
                        <dt>{t('verification.statusLabel')}</dt>
                        <dd data-testid={'portal-verification-' + kind + '-status'}>
                            <span className="sma-portal-badge">{statusLabel(t, record.status)}</span>
                        </dd>
                    </div>
                    <div>
                        <dt>{t('verification.files')}</dt>
                        <dd data-testid={'portal-verification-' + kind + '-files'}>
                            {uploaded.length === 0 && t('verification.noFiles')}
                            {uploaded.length > 0 && (
                                <ul className="sma-portal-links">
                                    {uploaded.map((file, index) => (
                                        <li key={index}>
                                            <a
                                                href={api.verificationFileUrl(kind, index)}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                data-testid={'portal-verification-' + kind + '-file-' + index}
                                            >
                                                {file && file.type ? file.type : t('verification.openFile')}
                                            </a>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </dd>
                    </div>
                </dl>

                <form
                    className="sma-portal-form"
                    onSubmit={(event) => submit(kind, event)}
                    data-testid={'portal-verification-form-' + kind}
                >
                    <h4>{t('verification.formTitle')}</h4>
                    {fields.map((key) => (
                        <React.Fragment key={key}>
                            <label htmlFor={'sma-verification-' + kind + '-' + key}>
                                {t('verification.field.' + key)}
                            </label>
                            <input
                                id={'sma-verification-' + kind + '-' + key}
                                type={key === 'email' ? 'email' : 'text'}
                                value={values[kind][key]}
                                onChange={(event) => setField(kind, key, event.target.value)}
                                data-testid={'portal-verification-' + kind + '-' + key}
                                disabled={busyKind !== ''}
                            />
                        </React.Fragment>
                    ))}
                    <label htmlFor={'sma-verification-' + kind + '-file'}>
                        {t('verification.file')}
                    </label>
                    <input
                        id={'sma-verification-' + kind + '-file'}
                        type="file"
                        accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf"
                        onChange={(event) => {
                            const picked = event.target.files && event.target.files[0] ? event.target.files[0] : null;
                            setFiles((previous) => ({ ...previous, [kind]: picked }));
                        }}
                        data-testid={'portal-verification-' + kind + '-file-input'}
                        disabled={busyKind !== ''}
                    />
                    <p className="sma-portal-hint">{t('verification.uploadHint')}</p>
                    <button
                        type="submit"
                        className="sma-portal-button"
                        data-testid={'portal-verification-' + kind + '-submit'}
                        disabled={busyKind !== ''}
                    >
                        {busyKind === kind ? t('verification.submitting') : t('verification.submit')}
                    </button>
                </form>
            </div>
        );
    }

    return (
        <section
            className="sma-portal-section"
            aria-labelledby="sma-portal-verification-title"
            data-testid="portal-verification"
        >
            <header className="sma-portal-section__head">
                <h2 id="sma-portal-verification-title">{t('verification.title')}</h2>
                <p>{t('verification.description')}</p>
            </header>

            {resource.status === 'loading' && <LoadingState />}
            {resource.status === 'error' && <ErrorState error={resource.error} onRetry={resource.retry} />}

            {notice !== '' && (
                <p className="sma-portal-notice" role="status" data-testid="portal-verification-notice">{notice}</p>
            )}
            {error !== '' && (
                <p className="sma-portal-error" role="alert" data-testid="portal-verification-error">{error}</p>
            )}

            {data && (
                <>
                    {renderKind('personal', PERSONAL_FIELDS, 'verification.personalTitle')}
                    {renderKind('address', ADDRESS_FIELDS, 'verification.addressTitle')}
                </>
            )}
        </section>
    );
}

export default VerificationScreen;
