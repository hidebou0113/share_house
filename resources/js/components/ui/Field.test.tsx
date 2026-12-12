import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { Field, Input, Select } from './Field';

describe('Field', () => {
    it('ラベルを指定した場合、入力欄とラベルが結び付くこと', () => {
        render(
            <Field label="メールアドレス">
                <Input type="email" />
            </Field>,
        );

        expect(screen.getByLabelText('メールアドレス')).toHaveAttribute('type', 'email');
    });

    it('補足を指定した場合、入力欄の説明として読み上げられること', () => {
        render(
            <Field label="メールアドレス" hint="ログインに使います">
                <Input />
            </Field>,
        );

        expect(screen.getByLabelText('メールアドレス')).toHaveAccessibleDescription('ログインに使います');
    });

    it('エラーを指定した場合、入力欄を不正な状態にしてエラー文を説明にすること', () => {
        render(
            <Field label="メールアドレス" error="メールアドレスを入力してください">
                <Input />
            </Field>,
        );

        const input = screen.getByLabelText('メールアドレス');
        expect(input).toHaveAttribute('aria-invalid', 'true');
        expect(input).toHaveAccessibleDescription('メールアドレスを入力してください');
        expect(input).toHaveClass('border-danger');
        expect(input).not.toHaveClass('hover:border-text-secondary');
    });

    it('エラーがない場合、入力欄の枠はborder-strongになること', () => {
        render(
            <Field label="名前">
                <Input />
            </Field>,
        );

        expect(screen.getByLabelText('名前')).toHaveClass('border-border-strong');
        expect(screen.getByLabelText('名前')).not.toHaveAttribute('aria-invalid');
    });

    it('キーボードでフォーカスした場合、primaryの輪を表示するクラスを持つこと', () => {
        render(
            <Field label="名前">
                <Input />
            </Field>,
        );

        const input = screen.getByLabelText('名前');
        input.focus();

        expect(input).toHaveFocus();
        expect(input).toHaveClass('focus-visible:outline-primary');
    });

    it('無効の場合、入力できない状態になること', () => {
        render(
            <Field label="名前">
                <Input disabled />
            </Field>,
        );

        expect(screen.getByLabelText('名前')).toBeDisabled();
        expect(screen.getByLabelText('名前')).toHaveClass('disabled:opacity-50');
    });

    it('Selectを入れた場合、ラベルと選択肢が結び付くこと', () => {
        render(
            <Field label="役割">
                <Select defaultValue="resident">
                    <option value="resident">住人</option>
                    <option value="admin">管理者</option>
                </Select>
            </Field>,
        );

        expect(screen.getByLabelText('役割')).toHaveValue('resident');
    });

    it('呼び出し側がidを渡した場合でも、ラベルと入力欄の結び付きを保つこと', () => {
        render(
            <Field label="名前" error="必須です">
                {/* @ts-expect-error Field owns the id; this checks the runtime guard as well. */}
                <Input id="name" />
            </Field>,
        );

        expect(screen.getByLabelText('名前')).toHaveAccessibleDescription('必須です');
    });

    it('Fieldの外でInputを使った場合、エラーになること', () => {
        expect(() => render(<Input />)).toThrow('Input と Select は Field の中で使ってください。');
    });
});
