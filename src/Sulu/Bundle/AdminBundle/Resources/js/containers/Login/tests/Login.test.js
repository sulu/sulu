// @flow
import React from 'react';
import {render, screen, waitFor} from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import Router from '../../../services/Router';
import userStore from '../../../stores/userStore';
import Login from '../Login';

jest.mock('../../../services/Router/Router', () => jest.fn(function() {
    this.attributes = {};
    this.reset = jest.fn();
}));

jest.mock('../../../utils/Translator');

const mockUserStoreLogin = jest.fn().mockReturnValue(Promise.resolve({}));
const mockUserStoreTwoFactorLogin = jest.fn().mockReturnValue(Promise.resolve({}));
const mockUserStoreClear = jest.fn();
const mockUserStoreForgotPassword = jest.fn().mockReturnValue(Promise.resolve({}));
const mockUserStoreResetPassword = jest.fn().mockReturnValue(Promise.resolve({}));
const mockUserStoreLoginError = jest.fn();
const mockUserStoreTwoFactorMethods = jest.fn();
const mockUserStoreTwoFactorError = jest.fn();
const mockUserStoreSetResetSuccess = jest.fn();
const mockUserStoreLoading = jest.fn().mockReturnValue(false);
const mockUserStoreForgotPasswordSuccess = jest.fn().mockReturnValue(false);
const mockUserStoreLoginMethod = jest.fn().mockReturnValue(false);
const mockUserStoreSetLoginMethod = jest.fn();
const mockUserStoreGetTwoFactorMethods = jest.fn().mockReturnValue([]);
const mockUserStoreHasSingleSignOn = jest.fn();
const mockUserStoreHasForgotPassword = jest.fn();
const mockUserStoreRedirectUrl = jest.fn().mockReturnValue('');

jest.mock('../../../stores/userStore', () => {
    return new class {
        clear() {
            return mockUserStoreClear();
        }

        login(data) {
            return mockUserStoreLogin(data);
        }

        twoFactorLogin(data) {
            return mockUserStoreTwoFactorLogin(data);
        }

        forgotPassword(data) {
            return mockUserStoreForgotPassword(data);
        }

        resetPassword(data) {
            return mockUserStoreResetPassword(data);
        }

        setTwoFactorMethods(data) {
            return mockUserStoreTwoFactorMethods(data);
        }

        setTwoFactorError(data) {
            return mockUserStoreTwoFactorError(data);
        }

        setLoginError(value) {
            return mockUserStoreLoginError(value);
        }

        setResetSuccess(value) {
            return mockUserStoreSetResetSuccess(value);
        }

        get loginMethod() {
            return mockUserStoreLoginMethod();
        }

        setLoginMethod(value) {
            return mockUserStoreSetLoginMethod(value);
        }

        get twoFactorMethods() {
            return mockUserStoreGetTwoFactorMethods();
        }

        hasSingleSignOn() {
            return mockUserStoreHasSingleSignOn();
        }

        hasForgotPassword() {
            return mockUserStoreHasForgotPassword();
        }

        get redirectUrl() {
            return mockUserStoreRedirectUrl();
        }

        get loading() {
            return mockUserStoreLoading();
        }

        get forgotPasswordSuccess() {
            return mockUserStoreForgotPasswordSuccess();
        }

        validatePassword(password: string): boolean {
            return (new RegExp('.{6,}')).test(password);
        }
    };
});

beforeEach(() => {
    mockUserStoreLoading.mockReturnValue(false);
    mockUserStoreForgotPasswordSuccess.mockReturnValue(false);
    mockUserStoreLoginMethod.mockReturnValue(false);
    mockUserStoreHasSingleSignOn.mockReturnValue(false);
    mockUserStoreHasForgotPassword.mockReturnValue(true);
    mockUserStoreRedirectUrl.mockReturnValue('');
    userStore.clear();
});

test('Should render the Login component when initialized is true', () => {
    const router = new Router();

    const {asFragment} = render(<Login initialized={true} onLoginSuccess={jest.fn()} router={router} />);

    expect(asFragment()).toMatchSnapshot();
});

test('Should render the component with loader', () => {
    const router = new Router();

    const {asFragment} = render(<Login initialized={false} onLoginSuccess={jest.fn()} router={router} />);

    expect(asFragment()).toMatchSnapshot();
});

test('Should render the LoginForm component with error', () => {
    const router = new Router();

    mockUserStoreLoading.mockReturnValueOnce(true);
    const {asFragment} = render(<Login initialized={true} onLoginSuccess={jest.fn()} router={router} />);

    expect(asFragment()).toMatchSnapshot();
});

test('Should not render forgot password button if forgot password is not available', () => {
    const router = new Router();
    mockUserStoreHasForgotPassword.mockReturnValue(false);

    render(<Login initialized={true} onLoginSuccess={jest.fn()} router={router} />);

    expect(screen.queryByRole('button', {name: 'sulu_admin.forgot_password'})).not.toBeInTheDocument();
});

test('Should render the Login with forgot password view', async() => {
    const user = userEvent.setup();
    const router = new Router();

    const {asFragment} = render(<Login initialized={true} onLoginSuccess={jest.fn()} router={router} />);

    await user.click(screen.getByRole('button', {name: 'sulu_admin.forgot_password'}));

    expect(asFragment()).toMatchSnapshot();
});

test('Should render the Login with forgot password with success', async() => {
    const user = userEvent.setup();
    const router = new Router();

    mockUserStoreForgotPasswordSuccess.mockReturnValueOnce(true);
    const {asFragment} = render(<Login initialized={true} onLoginSuccess={jest.fn()} router={router} />);

    await user.click(screen.getByRole('button', {name: 'sulu_admin.forgot_password'}));

    expect(asFragment()).toMatchSnapshot();
});

test('Should render the Login with reset password view', () => {
    const router = new Router();
    router.attributes.forgotPasswordToken = 'some-uuid';

    const {asFragment} = render(<Login initialized={true} onLoginSuccess={jest.fn()} router={router} />);

    expect(asFragment()).toMatchSnapshot();
});

test('Should call the submit handler of the login view', async() => {
    const user = userEvent.setup();
    const router = new Router();

    render(<Login initialized={true} onLoginSuccess={jest.fn()} router={router} />);

    await user.type(screen.getByLabelText('sulu_admin.username_or_email'), 'testUser');
    await user.type(screen.getByLabelText('sulu_admin.password'), 'testPassword');
    await user.click(screen.getByRole('button', {name: 'sulu_admin.login'}));

    expect(mockUserStoreLogin).toHaveBeenCalledWith({username: 'testUser', password: 'testPassword'});
});

test('Should call the submit handler of the forgot password view', async() => {
    const user = userEvent.setup();
    const router = new Router();

    render(<Login initialized={true} onLoginSuccess={jest.fn()} router={router} />);

    await user.click(screen.getByRole('button', {name: 'sulu_admin.forgot_password'}));
    await user.type(screen.getByLabelText('sulu_admin.username_or_email'), 'testUser');
    await user.click(screen.getByRole('button', {name: 'sulu_admin.reset'}));

    expect(mockUserStoreForgotPassword).toHaveBeenCalledWith({user: 'testUser'});
});

test('Should call the submit handler of the reset password view', async() => {
    const user = userEvent.setup();
    const promise = Promise.resolve(true);
    mockUserStoreResetPassword.mockReturnValue(promise);

    const router = new Router();
    router.attributes.forgotPasswordToken = 'some-uuid';
    const onLoginSuccess = jest.fn();

    render(<Login initialized={true} onLoginSuccess={onLoginSuccess} router={router} />);

    await user.type(screen.getByLabelText('sulu_admin.password'), 'testpassword');
    await user.type(screen.getByLabelText('sulu_admin.repeat_password'), 'testpassword');
    await user.click(screen.getByRole('button', {name: 'sulu_admin.reset_password'}));

    expect(mockUserStoreResetPassword).toHaveBeenCalledWith({
        password: 'testpassword',
        token: 'some-uuid',
    });

    await waitFor(() => expect(router.reset).toHaveBeenCalled());
    expect(onLoginSuccess).not.toHaveBeenCalled();
    expect(screen.getByRole('button', {name: 'sulu_admin.login'})).toBeInTheDocument();
});

test('Should keep the reset password view when the password could not be reset', async() => {
    const user = userEvent.setup();
    mockUserStoreResetPassword.mockReturnValue(Promise.resolve());

    const router = new Router();
    router.attributes.forgotPasswordToken = 'some-uuid';
    const onLoginSuccess = jest.fn();

    render(<Login initialized={true} onLoginSuccess={onLoginSuccess} router={router} />);

    await user.type(screen.getByLabelText('sulu_admin.password'), 'testpassword');
    await user.type(screen.getByLabelText('sulu_admin.repeat_password'), 'testpassword');
    await user.click(screen.getByRole('button', {name: 'sulu_admin.reset_password'}));

    await waitFor(() => expect(mockUserStoreResetPassword).toHaveBeenCalled());
    expect(router.reset).not.toHaveBeenCalled();
    expect(onLoginSuccess).not.toHaveBeenCalled();
    expect(screen.getByRole('button', {name: 'sulu_admin.reset_password'})).toBeInTheDocument();
});

test('Should not call the submit handler of the reset password view with an invalid password', async() => {
    const user = userEvent.setup();
    const promise = Promise.resolve();
    mockUserStoreResetPassword.mockReturnValue(promise);

    const router = new Router();
    router.attributes.forgotPasswordToken = 'some-uuid';

    render(<Login initialized={true} onLoginSuccess={jest.fn()} router={router} />);

    await user.type(screen.getByLabelText('sulu_admin.password'), 'test');
    await user.type(screen.getByLabelText('sulu_admin.repeat_password'), 'test');
    await user.click(screen.getByRole('button', {name: 'sulu_admin.reset_password'}));

    expect(mockUserStoreResetPassword).not.toHaveBeenCalled();

    await promise;

    expect(router.reset).not.toHaveBeenCalled();
});

test('Should not call the submit handler of the reset password view with not matching passwords', async() => {
    const user = userEvent.setup();
    const promise = Promise.resolve();
    mockUserStoreResetPassword.mockReturnValue(promise);

    const router = new Router();
    router.attributes.forgotPasswordToken = 'some-uuid';

    render(<Login initialized={true} onLoginSuccess={jest.fn()} router={router} />);

    await user.type(screen.getByLabelText('sulu_admin.password'), 'test');
    await user.type(screen.getByLabelText('sulu_admin.repeat_password'), 'testpassword');
    await user.click(screen.getByRole('button', {name: 'sulu_admin.reset_password'}));

    expect(mockUserStoreResetPassword).not.toHaveBeenCalled();

    await promise;

    expect(router.reset).not.toHaveBeenCalled();
});

test('Should render the Login with only username/email', () => {
    const router = new Router();
    mockUserStoreHasSingleSignOn.mockReturnValue(true);
    mockUserStoreLoginMethod.mockReturnValueOnce('');

    const {asFragment} = render(<Login initialized={true} onLoginSuccess={jest.fn()} router={router} />);

    expect(asFragment()).toMatchSnapshot();
});

test('Should render the Login with only password', () => {
    const router = new Router();
    mockUserStoreHasSingleSignOn.mockReturnValue(true);
    mockUserStoreLoginMethod.mockReturnValue('json_login');

    const {asFragment} = render(<Login initialized={true} onLoginSuccess={jest.fn()} router={router} />);

    expect(asFragment()).toMatchSnapshot();
});

test('Should stay on the login form after the username step with single sign on', async() => {
    const user = userEvent.setup();
    const router = new Router();
    const loginSuccessSpy = jest.fn();
    mockUserStoreHasSingleSignOn.mockReturnValue(true);
    mockUserStoreGetTwoFactorMethods.mockReturnValue([]);

    render(<Login initialized={true} onLoginSuccess={loginSuccessSpy} router={router} />);

    mockUserStoreLoginMethod.mockReturnValue('json_login');
    await user.type(screen.getByLabelText('sulu_admin.username_or_email'), 'testUser');
    await user.click(screen.getByRole('button', {name: 'sulu_admin.login'}));

    await waitFor(() => expect(mockUserStoreLogin).toHaveBeenCalled());
    expect(screen.queryByLabelText('sulu_admin.two_factor_verification_code')).not.toBeInTheDocument();
    expect(screen.getByLabelText('sulu_admin.username_or_email')).toBeInTheDocument();
    expect(loginSuccessSpy).not.toHaveBeenCalled();
});

test('Should show the two factor form after the password step with single sign on', async() => {
    const user = userEvent.setup();
    const router = new Router();
    const loginSuccessSpy = jest.fn();
    mockUserStoreHasSingleSignOn.mockReturnValue(true);
    mockUserStoreGetTwoFactorMethods.mockReturnValue(['email']);

    render(<Login initialized={true} onLoginSuccess={loginSuccessSpy} router={router} />);

    mockUserStoreLoginMethod.mockReturnValue('json_login');
    await user.type(screen.getByLabelText('sulu_admin.username_or_email'), 'testUser');
    await user.click(screen.getByRole('button', {name: 'sulu_admin.login'}));

    expect(await screen.findByLabelText('sulu_admin.two_factor_verification_code')).toBeInTheDocument();
    expect(loginSuccessSpy).not.toHaveBeenCalled();
});

test('Should reset the login method when going back to the login form', async() => {
    const user = userEvent.setup();
    const router = new Router();
    mockUserStoreHasSingleSignOn.mockReturnValue(true);
    mockUserStoreGetTwoFactorMethods.mockReturnValue(['email']);

    render(<Login initialized={true} onLoginSuccess={jest.fn()} router={router} />);

    mockUserStoreLoginMethod.mockReturnValue('json_login');
    await user.type(screen.getByLabelText('sulu_admin.username_or_email'), 'testUser');
    await user.click(screen.getByRole('button', {name: 'sulu_admin.login'}));
    await user.click(await screen.findByRole('button', {name: 'sulu_admin.back_to_login'}));

    expect(mockUserStoreSetLoginMethod).toHaveBeenCalledWith('');
    expect(screen.getByRole('button', {name: 'sulu_admin.login'})).toBeInTheDocument();
});
